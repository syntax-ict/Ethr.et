<?php

declare(strict_types=1);

namespace App\Services\Leave;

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
}
