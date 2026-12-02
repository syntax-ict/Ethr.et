<?php

declare(strict_types=1);

namespace App\Services\Attendance;

use App\Models\AttendanceRecord;
use App\Models\AttendanceSetting;
use App\Services\CurrentTenant;
use App\Support\TenantTime;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

/**
 * The days on which a missing record may be read as an absence (AR-ABS-10 and
 * AR-ABS-11), asked once so payroll, the timesheet, reconciliation, the absence
 * report and the employee timeline cannot disagree.
 *
 * For a span being read:
 *
 * 1. Only days that are over count: up to yesterday in the organisation's time
 *    zone (AR-ABS-04).
 * 2. The organisation must record attendance in that span (AR-ABS-10): a record
 *    of anyone in it, on a day of the span that is over, not voided and holding
 *    a punch. Otherwise there are no absences.
 * 3. No workday before the attendance start date is absent (AR-ABS-11). HR's
 *    date in the attendance settings, else the date of the organisation's first
 *    record that is not voided and holds a punch. With neither, no absences.
 *
 * Bound `scoped` and resolved at call time, so a memo never outlives a request
 * or a queued job. Every query states `tenant_id` itself on a scoped model: no
 * tenant resolved reads no rows and yields no window.
 */
final class AbsenceWindow
{
    /** @var array<string, array{0: string, 1: string}|null> */
    private array $windows = [];

    /** @var array<int, string|null> */
    private array $starts = [];

    /**
     * AR-ABS-11: the day from which workdays may be absent, Y-m-d, or null.
     */
    public function startDate(int $tenantId): ?string
    {
        if (array_key_exists($tenantId, $this->starts)) {
            return $this->starts[$tenantId];
        }

        $set = AttendanceSetting::query()
            ->where('tenant_id', $tenantId)
            ->first(['id', 'tenant_id', 'attendance_start_date'])
            ?->attendance_start_date;

        if ($set !== null) {
            return $this->starts[$tenantId] = Carbon::parse($set)->format('Y-m-d');
        }

        $first = AttendanceRecord::query()
            ->where('tenant_id', $tenantId)
            ->attended()
            ->min('date');

        return $this->starts[$tenantId] = $first === null ? null : Carbon::parse($first)->format('Y-m-d');
    }

    /**
     * AR-ABS-11 alone, for a live figure about today: may a workday on this
     * day be read as absent? Today is not over, so AR-ABS-04's yesterday clip
     * and AR-ABS-10's span test do not apply to a presence share, but a day
     * before the attendance start date, or an organisation with none, expects
     * no one.
     */
    public function countsOn(int $tenantId, string $day): bool
    {
        $start = $this->startDate($tenantId);

        return $start !== null && $day >= $start;
    }

    /**
     * The inclusive [first, last] days of the span that can hold an absence,
     * or null when none can.
     *
     * @return array{0: string, 1: string}|null
     */
    public function for(int $tenantId, CarbonInterface $from, CarbonInterface $to): ?array
    {
        $first = $from->format('Y-m-d');
        $key = "{$tenantId}|{$first}|{$to->format('Y-m-d')}";

        if (array_key_exists($key, $this->windows)) {
            return $this->windows[$key];
        }

        return $this->windows[$key] = $this->compute($tenantId, $first, $to->format('Y-m-d'));
    }

    /**
     * Drop what was read, after a setting or a record changed in this process.
     */
    public function forget(): void
    {
        $this->windows = [];
        $this->starts = [];
    }

    /**
     * @param  array{0: string, 1: string}|null  $window
     */
    public static function contains(?array $window, string $day): bool
    {
        return $window !== null && $day >= $window[0] && $day <= $window[1];
    }

    /**
     * @return array{0: string, 1: string}|null
     */
    private function compute(int $tenantId, string $from, string $to): ?array
    {
        $yesterday = TenantTime::today(app(CurrentTenant::class)->tenantFor($tenantId))->subDay()->format('Y-m-d');
        $end = min($to, $yesterday);

        if ($end < $from) {
            return null;
        }

        $recorded = AttendanceRecord::query()
            ->where('tenant_id', $tenantId)
            ->whereDate('date', '>=', $from)
            ->whereDate('date', '<=', $end)
            ->attended()
            ->exists();

        if (! $recorded) {
            return null;
        }

        $start = $this->startDate($tenantId);

        if ($start === null) {
            return null;
        }

        $begin = max($from, $start);

        return $begin <= $end ? [$begin, $end] : null;
    }
}
