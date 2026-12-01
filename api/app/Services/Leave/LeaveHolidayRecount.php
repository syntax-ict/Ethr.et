<?php

declare(strict_types=1);

namespace App\Services\Leave;

use App\Enums\LeaveStatus;
use App\Enums\OrgScope;
use App\Models\AuditLog;
use App\Models\Employee;
use App\Models\Holiday;
use App\Models\LeaveBalance;
use App\Models\LeaveRequest;
use App\Models\User;
use App\Notifications\LeaveRecountedNotification;
use App\Notifications\LeaveRecountSummaryNotification;
use App\Services\CurrentTenant;
use App\Services\Payroll\PayrollPeriodLock;
use App\Support\TenantTime;
use App\Traits\DispatchesWebhooks;
use App\Traits\SendsNotifications;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Counts again a leave request that was counted before the holiday rows of its
 * year existed (LVR-DAYS-10, docs/LEAVE-RULES.md item 23, Reading B, ruled by
 * the owner on 2026-11-30).
 *
 * A request is counted once, when it is filed (LVR-DAYS-06). One filed for a
 * year whose rows a run has not yet made charges Labour Day as a working day.
 * When the run makes the rows, this takes the days back off the request and
 * gives them back to the balance, and the employee and HR are told.
 *
 * What it will and will not do:
 *
 * - It reads only holidays a run made (`holidays.source` is `auto_detect` or
 *   `roll_forward`). A holiday HR added by hand recounts nothing: LVR-DAYS-06
 *   stands for it.
 * - It reads only a holiday made after the request was last counted
 *   (`days_counted_at`, else `created_at`), so a request is recounted once for
 *   a holiday, and a request filed after the rows existed is never touched.
 * - A request that has started, or has ended, is never changed. A started one
 *   is listed for HR so that someone can decide by hand.
 * - A request in a payroll period that is already approved is skipped and
 *   reported. Void and reprocess the run, and the next run recounts it.
 * - It never gives back more than the days a new holiday took: a date that was
 *   a rest day when the request was filed, or that already had a holiday, gives
 *   nothing, and the result is never below a fresh count.
 *
 * Needs the tenant to be the current one: both callers have it (the roll-forward
 * run sets it, and so does RecountLeaveForHolidaysJob). Every query states
 * `tenant_id` itself.
 */
final class LeaveHolidayRecount
{
    use DispatchesWebhooks, SendsNotifications;

    /** The processes whose rows count: a row HR made by hand has a NULL source. */
    public const SOURCES = ['auto_detect', 'roll_forward'];

    public function __construct(
        private readonly LeaveDayCalculator $calculator,
        private readonly PayrollPeriodLock $payroll,
    ) {}

    /**
     * @return array{
     *     year: int,
     *     changed: list<array<string, mixed>>,
     *     skipped: list<array<string, mixed>>,
     *     started: list<array<string, mixed>>,
     *     days_given_back: float,
     * }
     */
    public function forYear(int $tenantId, int $year): array
    {
        $current = app(CurrentTenant::class);
        if ($current->id() !== $tenantId) {
            throw new \LogicException('forYear() needs the tenant it recounts for to be current.');
        }

        $tenant = $current->tenantFor($tenantId);
        $today = TenantTime::today($tenant)->format('Y-m-d');
        $summary = ['year' => $year, 'changed' => [], 'skipped' => [], 'started' => [], 'days_given_back' => 0.0];

        $ids = $this->candidates($tenantId, $year)
            ->whereDate('start_date', '>', $today)
            ->orderBy('id')
            ->pluck('id');

        foreach ($ids as $id) {
            $line = $this->recount($tenantId, (int) $id, $today);
            if ($line === null) {
                continue;
            }

            match ($line['outcome']) {
                'changed' => $summary['changed'][] = $line,
                'skipped' => $summary['skipped'][] = $line,
                default => null,
            };
        }

        foreach ($summary['changed'] as $line) {
            $summary['days_given_back'] += $line['before'] - $line['after'];
        }

        $summary['started'] = $this->started($tenantId, $year, $today);

        $this->tell($tenantId, $summary);

        return $summary;
    }

    /**
     * Pending or approved requests with a day in $year, of a type counted in
     * working days, that sit in the same span as a holiday a run made after the
     * request was last counted. A first cut in SQL: the exact dates, the branch
     * and the person's own working days are settled per request.
     *
     * @return Builder<LeaveRequest>
     */
    private function candidates(int $tenantId, int $year): Builder
    {
        return LeaveRequest::query()
            ->where('leave_requests.tenant_id', $tenantId)
            ->whereIn('leave_requests.status', [LeaveStatus::PENDING, LeaveStatus::APPROVED])
            ->whereDate('leave_requests.start_date', '<=', "{$year}-12-31")
            ->whereDate('leave_requests.end_date', '>=', "{$year}-01-01")
            ->whereHas('leaveType', fn ($q) => $q->where('leave_types.tenant_id', $tenantId)->where('counts_calendar_days', false))
            // The soft-deleted are left out, so a leaver is not named in every monthly summary.
            ->whereHas('employee', fn ($q) => $q->where('employees.tenant_id', $tenantId))
            ->whereExists(function ($sub) use ($tenantId): void {
                $sub->selectRaw('1')
                    ->from('holidays')
                    ->where('holidays.tenant_id', $tenantId)
                    ->where('holidays.is_active', true)
                    ->whereIn('holidays.source', self::SOURCES)
                    ->whereRaw('date(holidays.date) >= date(leave_requests.start_date)')
                    ->whereRaw('date(holidays.date) <= date(leave_requests.end_date)')
                    ->whereRaw('holidays.created_at > COALESCE(leave_requests.days_counted_at, leave_requests.created_at)');
            });
    }

    /**
     * Requests that have started, under way or over, that a new holiday falls in:
     * never changed, listed for HR. `ended` says the leave is already taken.
     *
     * @return list<array<string, mixed>>
     */
    private function started(int $tenantId, int $year, string $today): array
    {
        $lines = [];

        $running = $this->candidates($tenantId, $year)
            ->whereDate('start_date', '<=', $today)
            ->with(['leaveType'])
            ->orderBy('id')
            ->get();

        foreach ($running as $request) {
            try {
                $employee = Employee::query()->where('tenant_id', $tenantId)->find($request->employee_id);
                if ($employee === null) {
                    continue;
                }

                $late = $this->lateHolidays($tenantId, $request, $employee, $this->markerOf($request));
                if ($late === []) {
                    continue;
                }

                $lines[] = [...$this->describe($request, $employee), 'outcome' => 'started', 'ended' => $request->end_date->format('Y-m-d') < $today, 'holidays' => array_values($late)];
            } catch (Throwable $e) {
                Log::warning('LeaveHolidayRecount: a started request could not be read', ['request' => $request->public_id, 'error' => $e->getMessage()]);
            }
        }

        return $lines;
    }

    /**
     * One request, in a transaction of its own. Null when there was nothing to
     * do (it changed since the candidates were read), otherwise the line for the
     * summary.
     *
     * @return array<string, mixed>|null
     */
    private function recount(int $tenantId, int $id, string $today): ?array
    {
        $employee = null;
        $request = null;

        try {
            $result = DB::transaction(function () use ($tenantId, $id, $today, &$employee, &$request): ?array {
                // Taken before the holidays are read: one made while this runs is then after
                // the marker, and the next run counts it.
                $countedAt = now();
                $request = LeaveRequest::query()->where('tenant_id', $tenantId)->whereKey($id)->lockForUpdate()->first();
                if ($request === null
                    || ! in_array($request->status, [LeaveStatus::PENDING, LeaveStatus::APPROVED], true)
                    || $request->start_date->format('Y-m-d') <= $today) {
                    return null;
                }

                $employee = Employee::query()->where('tenant_id', $tenantId)->find($request->employee_id);
                if ($employee === null) {
                    return [...$this->describe($request, null), 'outcome' => 'skipped', 'reason' => 'employee_missing'];
                }

                $start = $request->start_date->copy()->startOfDay();
                $end = $request->end_date->copy()->startOfDay();

                if ($this->payroll->anyClosed($employee->id, $start, $end)) {
                    return [...$this->describe($request, $employee), 'outcome' => 'skipped', 'reason' => 'payroll_closed'];
                }

                $late = $this->lateHolidays($tenantId, $request, $employee, $this->markerOf($request));
                $stored = (float) $request->days;
                $target = $stored;

                if ($late !== []) {
                    $fresh = $this->calculator->calculateDays($start, $end, $tenantId, $employee->branch_id, $employee);
                    $target = min($stored, max($stored - count($late), $fresh));
                }

                $line = [...$this->describe($request, $employee), 'outcome' => 'unchanged', 'before' => $stored, 'after' => $target, 'cancelled' => false, 'holidays' => array_values($late)];

                if ($target >= $stored) {
                    // Looked at, nothing to give back: the marker alone. Not a change to the
                    // request, so `updated_at` stays (payroll reads it to see a request move).
                    $request->timestamps = false;
                    $request->forceFill(['days_counted_at' => $countedAt])->save();

                    return $line;
                }

                $wasPending = $request->status === LeaveStatus::PENDING;
                $cancelled = $target <= 0.0;

                // A cancelled request keeps the days it was charged, as an employee's cancel and a
                // recall-cancel leave them; the balance gets back what it was charged.
                $request->forceFill([
                    'days_counted_at' => $countedAt,
                    ...($cancelled ? ['status' => LeaveStatus::CANCELLED] : ['days' => $target]),
                ])->save();

                $balance = LeaveBalance::query()
                    ->where('tenant_id', $tenantId)
                    ->where('employee_id', $request->employee_id)
                    ->where('leave_type_id', $request->leave_type_id)
                    ->where('year', LeaveYear::forTenantId($tenantId)->yearOf($request->start_date))
                    ->lockForUpdate()
                    ->first();

                if ($balance !== null) {
                    $column = $wasPending ? 'pending_days' : 'used_days';
                    $balance->update([$column => max(0.0, round((float) $balance->{$column} - ($stored - $target), 1))]);
                }

                return [...$line, 'outcome' => 'changed', 'cancelled' => $cancelled];
            });
        } catch (Throwable $e) {
            Log::warning('LeaveHolidayRecount: a request could not be recounted', ['request_id' => $id, 'error' => $e->getMessage()]);

            return [
                ...($request instanceof LeaveRequest ? $this->describe($request, $employee) : ['public_id' => null, 'employee' => null, 'type' => null, 'start' => null, 'end' => null]),
                'outcome' => 'skipped',
                'reason' => 'error',
            ];
        }

        if ($result !== null && $result['outcome'] === 'changed' && $request instanceof LeaveRequest) {
            $this->afterCommit($request, $employee, $result);
        }

        return $result;
    }

    /**
     * The audit entry and the employee's notice, after the change has committed.
     *
     * @param  array<string, mixed>  $line
     */
    private function afterCommit(LeaveRequest $request, ?Employee $employee, array $line): void
    {
        try {
            AuditLog::record('leave.recounted', $request, [
                'days_before' => $line['before'],
                'days_after' => $line['after'],
                'cancelled' => $line['cancelled'],
                'holidays' => array_map(fn (array $h): array => ['name' => $h['name'], 'date' => $h['date']], $line['holidays']),
            ]);
        } catch (Throwable $e) {
            Log::warning('LeaveHolidayRecount: the audit entry could not be written', ['request' => $request->public_id, 'error' => $e->getMessage()]);
        }

        $this->webhook((int) $request->tenant_id, 'leave.changed', [
            'public_id' => $request->public_id,
            'employee_name' => $employee?->name,
            'status' => $request->status->value,
            'end_date' => $request->end_date->format('Y-m-d'),
            'days' => $line['after'],
            'reason' => 'holiday_recount',
        ]);

        $this->notify($this->userOf($employee), new LeaveRecountedNotification(
            publicId: $request->public_id,
            leaveType: (string) $line['type'],
            start: (string) $line['start'],
            end: (string) $line['end'],
            before: (float) $line['before'],
            after: (float) $line['after'],
            cancelled: (bool) $line['cancelled'],
            holidays: $line['holidays'],
        ));
    }

    /**
     * One summary for the people who administer leave over the whole
     * organisation (the recall policy's rule), when anything changed, was
     * skipped, or could not be changed because it had started.
     *
     * @param  array<string, mixed>  $summary
     */
    private function tell(int $tenantId, array $summary): void
    {
        if ($summary['changed'] === [] && $summary['skipped'] === [] && $summary['started'] === []) {
            return;
        }

        $recipients = User::query()
            ->with('customRole')
            ->where('tenant_id', $tenantId)
            ->where('status', 'active')
            ->get()
            ->filter(fn (User $user): bool => $user->hasPermission('leave.adjustBalance') && $user->orgScope() === OrgScope::ALL)
            ->values();

        $this->notify($recipients, new LeaveRecountSummaryNotification(
            year: (int) $summary['year'],
            changed: $summary['changed'],
            skipped: $summary['skipped'],
            started: $summary['started'],
            daysGivenBack: (float) $summary['days_given_back'],
        ));
    }

    /**
     * The dates of the request that a holiday a run made after the request was
     * last counted now takes off, with the holiday's name: a date that
     * - has such a holiday, for the whole organisation or the person's branch;
     * - has no other active holiday that was there when the request was counted
     *   (counted by DISTINCT date: nothing stops two rows for one date); and
     * - is a day the person is scheduled to work today.
     *
     * @return array<string, array{name: string, date: string}> keyed by date
     */
    private function lateHolidays(int $tenantId, LeaveRequest $request, Employee $employee, Carbon $marker): array
    {
        $start = $request->start_date->copy()->startOfDay();
        $end = $request->end_date->copy()->startOfDay();

        /** @var Collection<int, Holiday> $rows */
        $rows = Holiday::query()
            ->where('tenant_id', $tenantId)
            ->where('is_active', true)
            ->whereDate('date', '>=', $start->format('Y-m-d'))
            ->whereDate('date', '<=', $end->format('Y-m-d'))
            ->where(function ($q) use ($employee): void {
                $q->whereNull('branch_id');
                if ($employee->branch_id) {
                    $q->orWhere('branch_id', $employee->branch_id);
                }
            })
            ->orderBy('id')
            ->get();

        $works = array_flip($this->calculator->scheduledDates($start, $end, $tenantId, $employee));
        $late = [];

        foreach ($rows->groupBy(fn (Holiday $h): string => $h->date->format('Y-m-d')) as $date => $group) {
            if (! isset($works[$date])) {
                continue;
            }

            $new = $group->first(fn (Holiday $h): bool => in_array($h->source, self::SOURCES, true) && $h->created_at?->gt($marker) === true);
            $before = $group->contains(fn (Holiday $h): bool => $h->created_at !== null && $h->created_at->lte($marker));

            if ($new !== null && ! $before) {
                $late[(string) $date] = ['name' => $new->name, 'name_am' => $new->name_am, 'date' => (string) $date];
            }
        }

        ksort($late);

        return $late;
    }

    private function markerOf(LeaveRequest $request): Carbon
    {
        return ($request->days_counted_at ?? $request->created_at ?? Carbon::now())->copy();
    }

    /**
     * What the summary and the notices say about a request.
     *
     * @return array<string, mixed>
     */
    private function describe(LeaveRequest $request, ?Employee $employee): array
    {
        return [
            'public_id' => $request->public_id,
            'employee' => $employee?->name,
            'type' => $request->leaveType?->name,
            'start' => $request->start_date->format('Y-m-d'),
            'end' => $request->end_date->format('Y-m-d'),
        ];
    }
}
