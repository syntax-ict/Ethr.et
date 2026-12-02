<?php

declare(strict_types=1);

namespace Tests\Accuracy\Oracle;

/**
 * One reading of every Undecided rule. The oracle answers under the baseline
 * and again under each single alternative; a field that changes between them
 * is Undecided, a field that does not is answered.
 *
 * Ruled 2026-12-01 and no longer readings: AR-CLOCK-06, AR-CLOCK-07 and
 * AR-STATUS-07 (every punch is cut to the whole minute where it enters, in
 * CaseAdapter, so every window is in whole minutes and no span has seconds
 * left over), AR-NIGHT-05 (the closing windows and the automatic check-out
 * boundary are inclusive), AR-DAY-12 (exactly 5 minutes is within).
 *
 * Ruled 2026-12-01, amended 2026-12-02, and no longer readings: AR-MIN-08,
 * AR-MIN-09 and AR-OT-14 (a day's minutes and overlapping overtime). From the
 * date in `attendance.day_reading` they are Decided and read by DayReader;
 * before it the reading is AR-MIN-18, which CaseAdapter keeps as Implemented.
 */
final class Readings
{
    /** @param array<string, mixed> $flags */
    public function __construct(private readonly array $flags = []) {}

    /**
     * Every alternative reading, with the rule it belongs to.
     *
     * @return list<array{0: string, 1: self}>
     */
    public static function alternatives(): array
    {
        return [
            ['AR-ABS-08', new self(['leave_day_off' => true])],
            ['AR-OT-13', new self(['calendar_day_class' => true])],
        ];
    }

    public function flag(string $name): mixed
    {
        return $this->flags[$name] ?? false;
    }

    /** A window "at most N", in seconds. Punches are whole minutes, so this is a whole minute comparison (AR-CLOCK-06, AR-DAY-12). */
    public function atMost(int $seconds, int $limitSeconds): bool
    {
        return $seconds <= $limitSeconds;
    }

    /** Inside a closing window of `$limitSeconds`, the boundary included (AR-NIGHT-05). */
    public function inside(int $seconds, int $limitSeconds): bool
    {
        return $seconds <= $limitSeconds;
    }
}
