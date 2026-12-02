<?php

declare(strict_types=1);

namespace App\Services\Leave;

use App\Models\LeaveType;
use App\Models\Tenant;
use App\Services\Payroll\StatutoryRules;
use Illuminate\Support\Carbon;

/**
 * The law as a floor under a leave type's own seniority formula (LVR-ENT-06,
 * ruled 2026-12-01). Proclamation 1156/2019 Art. 77(1): 16 working days for the
 * first year, plus one for every additional two years, so `16 + intdiv(y - 1, 2)`
 * for y completed years. The type's formula is the one the engine runs
 * (LeaveBalanceService::yearlyEntitlement): `default + intdiv(max(0, y - reading),
 * every) x extra`. It is run for every y from 1 to 45; comparing the fields one
 * by one is wrong (16, every 4, extra 2 is below the law at 3 years and above it
 * at 4; 20 with the step cleared is below it from 11 years).
 */
final class SeniorityFloor
{
    /** The longest service the check looks at, in completed years. */
    public const LAST_YEAR = 45;

    /**
     * The first completed year at which the type gives less than the law, or
     * null if it never does.
     *
     * @return array{year: int, days: float, law: float, short: float}|null
     */
    public static function firstShortfall(
        float $defaultDays,
        ?int $every,
        ?float $extra,
        int $reading,
        float $lawBase = 16.0,
        int $lawEvery = 2,
        float $lawExtra = 1.0,
    ): ?array {
        $stepped = $every !== null && $every > 0 && $extra !== null && $extra > 0;

        for ($year = 1; $year <= self::LAST_YEAR; $year++) {
            $days = $defaultDays + ($stepped ? intdiv(max(0, $year - $reading), $every) * $extra : 0.0);
            $law = $lawBase + intdiv($year - 1, $lawEvery) * $lawExtra;

            if ($days < $law) {
                return ['year' => $year, 'days' => $days, 'law' => $law, 'short' => $law - $days];
            }
        }

        return null;
    }

    /**
     * The law's base days, step interval and extra days: the statutory
     * parameters in force for the organisation (`leave.annual.base_days`,
     * `leave.annual.seniority`). Null when either is not in force: there is
     * nothing to hold a type to.
     *
     * @return array{0: float, 1: int, 2: float}|null
     */
    public static function lawFor(?Tenant $tenant): ?array
    {
        if ($tenant === null) {
            return null;
        }

        $rules = app(StatutoryRules::class)->for($tenant, Carbon::today());
        $base = $rules->find('leave.annual.base_days');
        $step = $rules->find('leave.annual.seniority');

        return is_numeric($base) && is_array($step) && (int) ($step['every_years'] ?? 0) > 0 && (float) ($step['extra_days'] ?? 0) > 0
            ? [(float) $base, (int) $step['every_years'], (float) $step['extra_days']]
            : null;
    }

    /**
     * The shortfall of a stored leave type against the law, for the code
     * `annual` only (the code whose days the floor holds, LVR-ENT-05).
     *
     * @return array{year: int, days: float, law: float, short: float}|null
     */
    public static function shortfallOf(LeaveType $type, ?Tenant $tenant): ?array
    {
        $law = self::lawFor($tenant);
        if ($law === null || strtolower((string) $type->code) !== 'annual') {
            return null;
        }

        return self::firstShortfall(
            (float) $type->default_days,
            $type->seniority_every_years !== null ? (int) $type->seniority_every_years : null,
            $type->seniority_extra_days !== null ? (float) $type->seniority_extra_days : null,
            (int) $type->seniority_first_step_after_years,
            $law[0],
            $law[1],
            $law[2],
        );
    }

    /** The first completed year at which a stored annual type gives less than the law, or null. */
    public static function firstYearBelowLaw(LeaveType $type, ?Tenant $tenant): ?int
    {
        $short = self::shortfallOf($type, $tenant);

        return $short === null ? null : $short['year'];
    }
}
