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
 * One query per leave type reads the balances joined to their employees, in
 * chunks of 500 by balance id, and the rows to raise are written one statement
 * per (old value, new value) pair in each chunk, so a large organisation costs
 * a few hundred statements and not one per row: the maintenance route that runs
 * a migration has a 30 second limit.
 *
 * The one application class it calls is LeaveYear (`of`, `current`, `starts`,
 * `monthEnds`), a calendar helper with no model behind it. If a later change
 * made those methods depend on a later column, a fresh install would fail here
 * at once in CI.
 *
 * Every type is on reading 0 when this runs (the migration before it sets that),
 * and the old rule was reading 0, so the old value is computed at reading 0.
 */
return new class extends Migration
{
    private const CHUNK = 500;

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
            $startOfYear = $leaveYear->starts($year);
            $endOfYear = $leaveYear->monthEnds($year, 12);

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
                $reading = $this->reading($type, $year);

                DB::table('leave_balances as b')
                    ->join('employees as e', function ($join): void {
                        $join->on('e.id', '=', 'b.employee_id')->on('e.tenant_id', '=', 'b.tenant_id');
                    })
                    ->where('b.tenant_id', $tenant->id)
                    ->where('e.tenant_id', $tenant->id)
                    ->where('b.leave_type_id', $type->id)
                    ->where('b.year', $year)
                    ->whereNotNull('e.hire_date')
                    ->select(['b.id', 'b.entitled_days', 'e.hire_date', 'e.termination_date'])
                    ->chunkById(self::CHUNK, function ($rows) use ($tenant, $type, $reading, $startOfYear, $endOfYear, &$raised, &$leftForHr): void {
                        $groups = [];

                        foreach ($rows as $row) {
                            $hired = Carbon::parse($row->hire_date)->startOfDay();
                            $left = $row->termination_date === null ? null : Carbon::parse($row->termination_date)->startOfDay();

                            $old = $this->entitlement($type, $hired, null, $startOfYear, 0);
                            $new = $this->entitlement($type, $hired, $left, $endOfYear, $reading);
                            if ($new <= $old) {
                                continue;
                            }

                            $held = round((float) $row->entitled_days, 1);
                            if ($held === round($new, 1)) {
                                continue;
                            }
                            if ($held !== round($old, 1)) {
                                $leftForHr++;

                                continue;
                            }

                            $groups[$row->entitled_days.'|'.$new][] = $row->id;
                        }

                        foreach ($groups as $key => $ids) {
                            [$heldValue, $newValue] = explode('|', (string) $key);

                            // Only a row still at the old value is written.
                            $raised += DB::table('leave_balances')
                                ->where('tenant_id', $tenant->id)
                                ->whereIn('id', $ids)
                                ->where('entitled_days', $heldValue)
                                ->update(['entitled_days' => $newValue, 'updated_at' => now()]);
                        }
                    }, 'b.id', 'id');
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

    /** The reading for a leave year: the latest history entry not after it, else the stored one. */
    private function reading(object $type, int $year): int
    {
        $reading = (int) $type->seniority_first_step_after_years;
        $history = is_string($type->seniority_first_step_history) ? json_decode($type->seniority_first_step_history, true) : null;

        if (is_array($history)) {
            usort($history, fn (array $x, array $y): int => (int) $x['from_year'] <=> (int) $y['from_year']);
            foreach ($history as $entry) {
                if ((int) $entry['from_year'] <= $year) {
                    $reading = (int) $entry['value'];
                }
            }
        }

        return $reading;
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
