<?php

declare(strict_types=1);

use App\Services\Leave\LeaveYear;
use Carbon\Carbon;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * A step reached during a leave year counts for the whole year (LVR-ACC-07 and
 * LVR-ACC-08, ruled 2026-12-01).
 *
 * A type with annual or one-time accrual used to take its entitlement at the
 * leave year's FIRST day, so a step reached in March counted only from next
 * year. It now takes it at the year's LAST day (or the termination date, if
 * earlier). This raises the CURRENT leave year's rows once, so the people who
 * already have a row do not wait for next year.
 *
 * Only an untouched row is raised: one whose entitled days are still exactly the
 * start-of-year value the old rule wrote. A row an import or HR changed is left
 * as it is and counted in the log, per organisation, for HR to look at. Nothing
 * is lowered, nothing is notified, and the work is plain statements on the
 * tables (each one naming `tenant_id`), so it needs no tenant context and calls
 * no model. It is safe to run twice: a raised row no longer holds the old value.
 *
 * Every type is on reading 0 when this runs (the migration before it sets that),
 * and the old rule was reading 0, so the old value is computed at reading 0.
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->raise();
    }

    public function down(): void
    {
        // A raised row is not lowered: nothing records which rows were raised.
    }

    /**
     * @return array<int, array{raised: int, left_for_hr: int}> by tenant id, only where something was found
     */
    public function raise(): array
    {
        $found = [];

        foreach (DB::table('tenants')->select(['id', 'settings', 'timezone'])->get() as $tenant) {
            $settings = is_string($tenant->settings) ? json_decode($tenant->settings, true) : null;
            $kind = is_array($settings) && is_string($settings['leave_year'] ?? null) ? $settings['leave_year'] : LeaveYear::DEFAULT;
            $leaveYear = LeaveYear::of($kind, (string) ($tenant->timezone ?: 'Africa/Addis_Ababa'));
            $year = $leaveYear->current();

            $raised = 0;
            $leftForHr = 0;

            $types = DB::table('leave_types')
                ->where('tenant_id', $tenant->id)
                ->whereNull('deleted_at')
                ->where('accrual_type', '!=', 'monthly')
                ->where('seniority_every_years', '>', 0)
                ->where('seniority_extra_days', '>', 0)
                ->get();

            foreach ($types as $type) {
                $balances = DB::table('leave_balances')
                    ->where('tenant_id', $tenant->id)
                    ->where('leave_type_id', $type->id)
                    ->where('year', $year)
                    ->get();

                foreach ($balances as $balance) {
                    $employee = DB::table('employees')
                        ->where('tenant_id', $tenant->id)
                        ->where('id', $balance->employee_id)
                        ->first();
                    if ($employee === null || $employee->hire_date === null) {
                        continue;
                    }

                    $hired = Carbon::parse($employee->hire_date)->startOfDay();
                    $left = $employee->termination_date === null ? null : Carbon::parse($employee->termination_date)->startOfDay();

                    $old = $this->entitlement($type, $hired, null, $leaveYear->starts($year), 0);
                    $new = $this->entitlement($type, $hired, $left, $leaveYear->monthEnds($year, 12), $this->reading($type, $year));
                    if ($new <= $old) {
                        continue;
                    }

                    $held = round((float) $balance->entitled_days, 1);
                    if ($held === round($new, 1)) {
                        continue;
                    }
                    if ($held !== round($old, 1)) {
                        $leftForHr++;

                        continue;
                    }

                    // One conditional statement: only a row still at the old value is written.
                    $raised += DB::table('leave_balances')
                        ->where('tenant_id', $tenant->id)
                        ->where('id', $balance->id)
                        ->where('entitled_days', $balance->entitled_days)
                        ->update(['entitled_days' => $new, 'updated_at' => now()]);
                }
            }

            if ($raised > 0 || $leftForHr > 0) {
                $found[(int) $tenant->id] = ['raised' => $raised, 'left_for_hr' => $leftForHr];
                Log::info('leave.seniority.mid_year_step_raise', [
                    'tenant_id' => $tenant->id,
                    'leave_year' => $year,
                    'raised' => $raised,
                    'left_for_hr_because_entitled_days_was_changed' => $leftForHr,
                ]);
            }
        }

        return $found;
    }

    private function reading(object $type, int $year): int
    {
        $now = (int) $type->seniority_first_step_after_years;
        $from = $type->seniority_first_step_changes_from_year;

        return $from !== null && $year < (int) $from ? 1 - $now : $now;
    }

    /** The type's days plus its step for the years completed by `$asOf`, or by `$left` if that comes first. */
    private function entitlement(object $type, Carbon $hired, ?Carbon $left, Carbon $asOf, int $reading): float
    {
        $days = (float) $type->default_days;
        $until = $left !== null && $left->lt($asOf) ? $left : $asOf;

        if ($hired->lt($until)) {
            $years = (int) $hired->diffInYears($until);
            $days += intdiv(max(0, $years - $reading), (int) $type->seniority_every_years) * (float) $type->seniority_extra_days;
        }

        return $days;
    }
};
