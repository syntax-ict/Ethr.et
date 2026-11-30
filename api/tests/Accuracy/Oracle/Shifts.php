<?php

declare(strict_types=1);

namespace Tests\Accuracy\Oracle;

use DateTimeZone;

/** A shift from the fixture file, with its times as seconds after midnight. */
final class Shifts
{
    /**
     * @param  array<string, mixed>  $raw  one entry of fixtures/shifts.php
     * @return array{start: int, end: int, crosses: bool, grace: int, early: int, break: int, days: list<int>, split_out: ?int, split_in: ?int}
     */
    public static function normalise(array $raw): array
    {
        $start = self::seconds((string) $raw['start_time']);
        $end = self::seconds((string) $raw['end_time']);

        return [
            'start' => $start,
            'end' => $end,
            // AR-SHIFT-04: an end that is not after the start is on the next day.
            'crosses' => $end <= $start,
            'grace' => (int) $raw['grace_minutes'],
            'early' => (int) $raw['early_departure_minutes'],
            'break' => (int) $raw['break_minutes'],
            'days' => array_map('intval', explode(',', (string) $raw['working_days'])),
            // Section 11: the optional second segment, both set or both empty.
            'split_out' => isset($raw['split_out_time']) ? self::seconds((string) $raw['split_out_time']) : null,
            'split_in' => isset($raw['split_in_time']) ? self::seconds((string) $raw['split_in_time']) : null,
        ];
    }

    /**
     * Start and end moments of the shift worked on `$workDate`.
     *
     * @param  array{start: int, end: int, crosses: bool}  $shift
     * @return array{0: int, 1: int}
     */
    public static function window(array $shift, string $workDate, DateTimeZone $tz): array
    {
        $endDate = $shift['crosses'] ? Calendar::addDays($workDate, 1) : $workDate;

        return [
            Calendar::at($workDate, $shift['start'], $tz),
            Calendar::at($endDate, $shift['end'], $tz),
        ];
    }

    /**
     * The two moments of the gap on `$workDate`, or null for a shift with no second segment.
     * The register does not say how a split time earlier on the clock than the shift's start is
     * read; it is read as the next day, as an end is (AR-SHIFT-04). No fixture depends on it.
     *
     * @param  array{start: int, split_out: ?int, split_in: ?int}  $shift
     * @return array{0: int, 1: int}|null
     */
    public static function gap(array $shift, string $workDate, DateTimeZone $tz): ?array
    {
        if ($shift['split_out'] === null || $shift['split_in'] === null) {
            return null;
        }
        $moment = static fn (int $second): int => Calendar::at($second < $shift['start'] ? Calendar::addDays($workDate, 1) : $workDate, $second, $tz);

        return [$moment($shift['split_out']), $moment($shift['split_in'])];
    }

    private static function seconds(string $hhmm): int
    {
        [$h, $m] = array_map('intval', explode(':', $hhmm));

        return $h * 3600 + $m * 60;
    }
}
