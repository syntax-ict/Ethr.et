<?php

declare(strict_types=1);

namespace App\Services\Attendance;

use App\Enums\CorrectionKind;
use App\Enums\CorrectionStatus;
use App\Enums\ExpectedDay;
use App\Models\AttendanceCorrection;
use App\Models\AttendanceRecord;
use App\Models\Employee;
use App\Models\Shift;
use App\Models\Tenant;
use App\Support\TenantTime;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * The most a lateness decision may deduct for a DAY (AR-LATE-02, R2; ruled by
 * the owner through the development session on 2026-12-01, amended 2026-12-02;
 * no accountant has signed): the day's missed minutes (`DayMinutes`), less the
 * decisions already taken on the day's other records. Checked when a decision
 * is filed, counting the approved and the pending ones, and again when it is
 * approved, counting the approved ones: a decision that fitted when filed can
 * stop fitting when another is approved first.
 *
 * Applies to the work dates `DayReading` says are read as a day. Before them
 * the cap stays the record's own (`AttendanceEngine::missedMinutes`).
 *
 * Every query states `tenant_id` on its own chain.
 */
final class DayLatenessCap
{
    public function __construct(
        private readonly DayReading $reading,
        private readonly DayMinutes $minutes,
        private readonly AttendanceEngine $engine,
        private readonly ExpectedDays $expectedDays,
    ) {}

    /** Whether the record's work date is read as a day. */
    public function appliesTo(AttendanceRecord $record): bool
    {
        return $this->reading->appliesTo($record);
    }

    /**
     * What the day came to now, from all its records.
     *
     * @return array{worked: int, late: int, early: int, missed: int, settled: bool, shares: array<int, int>, shift: Shift|null}
     */
    public function read(AttendanceRecord $record): array
    {
        $zone = TenantTime::zone(Tenant::query()->find($record->tenant_id));
        $day = $record->date->format('Y-m-d');
        $dayOff = $this->engine->isDayOff($record, $zone);

        return $this->minutes->read($this->recordsOfDay($record), $zone, $dayOff, $this->clipFor((int) $record->tenant_id, (int) $record->employee_id, $day));
    }

    /**
     * The missed minutes of each of one person's days, read together: the same figure `missed()` gives for each,
     * from a fixed number of queries whatever the number of days (finding 5).
     *
     * @param  list<string>  $dates  work dates (Y-m-d) read as a day
     * @return array<string, int> date => missed minutes
     */
    public function missedOnDays(int $tenantId, int $employeeId, array $dates): array
    {
        if ($dates === []) {
            return [];
        }

        sort($dates);
        $first = $dates[0];
        $last = $dates[count($dates) - 1];
        $zone = TenantTime::zone(Tenant::query()->find($tenantId));
        $employee = Employee::query()->where('tenant_id', $tenantId)->find($employeeId);

        $byDate = AttendanceRecord::query()
            ->where('tenant_id', $tenantId)
            ->where('employee_id', $employeeId)
            ->whereDate('date', '>=', Carbon::parse($first)->subDay()->format('Y-m-d'))
            ->whereDate('date', '<=', $last)
            ->attended()
            ->with('shift')
            ->get()
            ->groupBy(fn (AttendanceRecord $r): string => $r->date->format('Y-m-d'));

        $off = [];
        if ($employee !== null) {
            foreach ($this->expectedDays->between(collect([$employee]), Carbon::parse($first), Carbon::parse($last)) as $day => $kinds) {
                $kind = $kinds[$employee->id] ?? null;
                $off[$day] = $kind === ExpectedDay::REST_DAY || $kind === ExpectedDay::HOLIDAY;
            }
        }

        $from = $this->reading->from();
        $missed = [];
        foreach ($dates as $date) {
            $clip = null;
            $before = Carbon::parse($date)->subDay()->format('Y-m-d');
            if ($from !== null && $before >= $from) {
                foreach ($byDate->get($before, collect()) as $r) {
                    $clip = $r->check_out === null ? $clip : max($clip ?? 0, $r->check_out->getTimestamp());
                }
            }
            $missed[$date] = $this->minutes->read($byDate->get($date, collect())->values(), $zone, $off[$date] ?? false, $clip)['missed'];
        }

        return $missed;
    }

    /** The day's missed minutes now, from all its records. */
    public function missed(AttendanceRecord $record): int
    {
        return $this->read($record)['missed'];
    }

    /**
     * What the day's OTHER records already carry: the approved deductions on
     * them and, when asked, the pending lateness decisions filed against them.
     * The record's own is left out: a new decision for it replaces its
     * approved one, and its own pending one is refused by the check that follows the cap (StoreCorrectionRequest).
     */
    public function taken(AttendanceRecord $record, bool $withPending): int
    {
        $others = $this->recordsOfDay($record)->reject(fn (AttendanceRecord $r): bool => $r->id === $record->id);

        $taken = (int) $others->sum(fn (AttendanceRecord $r): int => (int) ($r->metadata['pay_deduct_minutes'] ?? 0));

        if ($withPending && $others->isNotEmpty()) {
            $taken += (int) AttendanceCorrection::query()
                ->where('tenant_id', $record->tenant_id)
                ->whereIn('attendance_record_id', $others->pluck('id')->all())
                ->where('kind', CorrectionKind::LATENESS->value)
                ->where('status', CorrectionStatus::PENDING->value)
                ->sum('deduct_minutes');
        }

        return $taken;
    }

    /** The minutes a new decision may still deduct for the day, never below 0. */
    public function remaining(AttendanceRecord $record, bool $withPending): int
    {
        return max(0, $this->missed($record) - $this->taken($record, $withPending));
    }

    /**
     * The day's attended records of the employee (a punch, not voided), with
     * their shifts and their metadata.
     *
     * @return Collection<int, AttendanceRecord>
     */
    public function recordsOfDay(AttendanceRecord $record): Collection
    {
        return AttendanceRecord::query()
            ->where('tenant_id', $record->tenant_id)
            ->where('employee_id', $record->employee_id)
            ->whereDate('date', $record->date->format('Y-m-d'))
            ->attended()
            ->with('shift')
            ->get();
    }

    /**
     * The latest check-out among the person's records of the work date before
     * (R6, F7: one work date back, whatever reads the day), counting only dates
     * read as a day (R6b), or null.
     */
    public function clipFor(int $tenantId, int $employeeId, string $day): ?int
    {
        $from = $this->reading->from();
        if ($from === null) {
            return null;
        }

        $latest = AttendanceRecord::query()
            ->where('tenant_id', $tenantId)
            ->where('employee_id', $employeeId)
            ->whereDate('date', '<', $day)
            ->whereDate('date', '>=', max($from, Carbon::parse($day)->subDay()->format('Y-m-d')))
            ->attended()
            ->whereNotNull('check_out')
            ->max('check_out');

        return $latest === null ? null : Carbon::parse($latest, 'UTC')->getTimestamp();
    }
}
