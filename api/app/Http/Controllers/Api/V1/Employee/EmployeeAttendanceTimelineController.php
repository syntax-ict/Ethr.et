<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Employee;

use App\Enums\ExpectedDay;
use App\Http\Controllers\Controller;
use App\Models\AttendanceRecord;
use App\Models\Employee;
use App\Services\Attendance\AbsenceWindow;
use App\Services\Attendance\DayMinutes;
use App\Services\Attendance\DayReading;
use App\Services\Attendance\ExpectedDays;
use App\Services\CurrentTenant;
use App\Support\TenantTime;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * GET /employees/{employee}/attendance/timeline
 *
 * Daily attendance summary for a single employee, suitable for rendering
 * a calendar heatmap on the employee profile.
 *
 * Query params:
 *   - from  (Y-m-d) — defaults to 90 days ago
 *   - to    (Y-m-d) — defaults to today
 *
 * Response:
 *   {
 *     employee: { public_id, name },
 *     range: { from, to },
 *     totals: { present, late, absent, on_leave, total_minutes_worked },
 *     days: [
 *       { date, status, check_in, check_out, worked_minutes, source, late_minutes }
 *     ]
 *   }
 *
 * A day with no record is `absent` only when it was a workday inside
 * AbsenceWindow (AR-ABS-10, AR-ABS-11): a day that is over, in an
 * organisation that recorded attendance, and not before its attendance start
 * date. A record that is voided or holds no punch is no record (AR-ABS-04).
 * Otherwise a day says why not: `weekend` (a rest day by the person's shift or
 * the organisation's working week), `holiday`, `on_leave`, `not_employed`,
 * `upcoming` for a workday that is today or still ahead (today is not over),
 * or `not_tracked` for a past workday that attendance was not being recorded
 * for.
 */
class EmployeeAttendanceTimelineController extends Controller
{
    public function __construct(
        private readonly ExpectedDays $expectedDays,
        private readonly DayMinutes $dayMinutes,
        private readonly DayReading $reading,
    ) {}

    public function __invoke(Request $request, Employee $employee): JsonResponse
    {
        // Two dimensions, stated separately because they are separate questions:
        // may you read attendance at all, and may you read THIS employee.
        // attendance.view alone answers only the first -- it is in the $everyone
        // grant list -- and this endpoint returns 90 days of one named employee's
        // movements. EmployeePolicy::view() carries the orgScope() check.
        Gate::authorize('attendance.view');
        Gate::authorize('view', $employee);

        $from = $request->filled('from')
            ? Carbon::parse($request->input('from'))
            : Carbon::now()->subDays(90);

        $to = $request->filled('to')
            ? Carbon::parse($request->input('to'))
            : Carbon::now();

        $records = AttendanceRecord::query()
            ->where('employee_id', $employee->id)
            // One work date before the first day, to read the first from an earlier record's check-out (R6, F7).
            ->whereDate('date', '>=', $from->copy()->subDay()->toDateString())
            ->whereDate('date', '<=', $to->toDateString())
            ->attended()
            ->with('shift')
            ->orderBy('date')
            ->get();

        // Which days were workdays at all: the shift's or the organisation's
        // working week, holidays, approved leave and employment dates. Only a
        // workday that has passed with no record is an absence.
        $expected = $this->expectedDays->forEmployee($employee, $from, $to);
        $today = TenantTime::today(app(CurrentTenant::class)->get())->toDateString();
        $window = app(AbsenceWindow::class)->for($employee->tenant_id, $from, $to);

        $byDate = $records->keyBy(fn ($r) => Carbon::parse($r->date)->toDateString());
        $recordsByDate = $records->groupBy(fn ($r) => Carbon::parse($r->date)->toDateString());
        $zone = TenantTime::zone(app(CurrentTenant::class)->get());

        $days = [];
        $cursor = $from->copy();
        $totals = ['present' => 0, 'late' => 0, 'absent' => 0, 'on_leave' => 0, 'total_minutes_worked' => 0];

        while ($cursor->lte($to)) {
            $key = $cursor->toDateString();
            $record = $byDate->get($key);
            $kind = $expected[$key] ?? ExpectedDay::WORKDAY;
            $isWeekend = $kind === ExpectedDay::REST_DAY;

            if ($record) {
                $checkIn = $record->check_in ? Carbon::parse($record->check_in) : null;
                $checkOut = $record->check_out ? Carbon::parse($record->check_out) : null;
                $worked = $checkIn && $checkOut ? $checkIn->diffInMinutes($checkOut) : null;
                // From the work date read as a day, the day's own minutes from all its records, the break once.
                // A day with no closed record keeps null, as before the date.
                $closed = $recordsByDate->get($key, collect())->contains(fn ($r): bool => $r->check_in !== null && $r->check_out !== null);
                $worked = $this->reading->appliesOn($key)
                    ? ($closed ? (int) $this->dayMinutes->read($recordsByDate->get($key, collect()), $zone, true, $this->clipBefore($recordsByDate->all(), $key))['worked'] : null)
                    : $worked;
                $status = $record->status->value;

                if ($status === 'late') {
                    $totals['late']++;
                } else {
                    $totals['present']++;
                }
                if ($worked) {
                    $totals['total_minutes_worked'] += $worked;
                }

                $days[] = [
                    'date' => $key,
                    'status' => $status,
                    'check_in' => $checkIn?->format('H:i:s'),
                    'check_out' => $checkOut?->format('H:i:s'),
                    'worked_minutes' => $worked,
                    'source' => $record->source->value,
                    'late_minutes' => null,
                    'is_weekend' => $isWeekend,
                ];
            } else {
                $status = match ($kind) {
                    ExpectedDay::WORKDAY => match (true) {
                        AbsenceWindow::contains($window, $key) => 'absent',
                        $key >= $today => 'upcoming',
                        default => 'not_tracked',
                    },
                    ExpectedDay::REST_DAY => 'weekend',
                    ExpectedDay::HOLIDAY => 'holiday',
                    ExpectedDay::ON_LEAVE => 'on_leave',
                    ExpectedDay::NOT_EMPLOYED => 'not_employed',
                };

                if ($status === 'absent' || $status === 'on_leave') {
                    $totals[$status]++;
                }

                $days[] = [
                    'date' => $key,
                    'status' => $status,
                    'check_in' => null,
                    'check_out' => null,
                    'worked_minutes' => null,
                    'source' => null,
                    'late_minutes' => null,
                    'is_weekend' => $isWeekend,
                ];
            }

            $cursor->addDay();
        }

        return response()->json([
            'employee' => [
                'public_id' => $employee->public_id,
                'name' => $employee->name,
            ],
            'range' => [
                'from' => $from->toDateString(),
                'to' => $to->toDateString(),
            ],
            'totals' => $totals,
            'days' => $days,
        ]);
    }

    /**
     * The latest check-out among the records of the work date before $day, when that date is read as a day too (R6, R6b).
     *
     * @param  array<array-key, iterable<AttendanceRecord>>  $byDate
     */
    private function clipBefore(array $byDate, string $day): ?int
    {
        $before = Carbon::parse($day)->subDay()->toDateString();
        if (! $this->reading->appliesOn($before)) {
            return null;
        }

        $latest = null;
        foreach ($byDate[$before] ?? [] as $record) {
            if ($record->check_out !== null) {
                $latest = max($latest ?? 0, $record->check_out->getTimestamp());
            }
        }

        return $latest;
    }
}
