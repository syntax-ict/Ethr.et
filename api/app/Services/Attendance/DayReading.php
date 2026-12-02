<?php

declare(strict_types=1);

namespace App\Services\Attendance;

use App\Models\AttendanceRecord;
use App\Services\Payroll\StatutoryRules;
use Illuminate\Support\Carbon;

/**
 * Whether a work date is read as a DAY or record by record (AR-MIN-08,
 * AR-MIN-09, AR-OT-14; ruled by the owner through the development session on
 * 2026-12-01, amended 2026-12-02; no accountant has signed).
 *
 * The answer is the platform's locked rule `attendance.day_reading`, two dated
 * rows seeded by `2026_12_04_000001`: `per_record` up to 2026-12-31 and `day`
 * from 2027-01-01. It depends on the WORK DATE alone, never on the period
 * being read, the day a run is calculated, or the version a calculation log
 * carries, so a period that straddles the date reads each side its own way and
 * the timesheet and payroll agree day by day.
 *
 * It is read through StatutoryRules::platform(), as every rule is, and asked
 * for once: the reading is a step (once on, it stays on), so the first date it
 * is `day` is the effective date of the row that says so. With no row on file,
 * which is a deploy that runs before its migration, it answers `per_record`
 * (the reading before this change) and throws nothing.
 *
 * A record with no tenant (an in-memory one, as the classifier's unit tests
 * build) is read as before.
 */
final class DayReading
{
    public const CODE = 'attendance.day_reading';

    public const PER_RECORD = 'per_record';

    public const DAY = 'day';

    /** A date far enough ahead to be on the last row of any dated sequence. */
    private const LAST_ROW_ON = '2200-01-01';

    private bool $resolved = false;

    private ?string $from = null;

    public function __construct(private readonly StatutoryRules $rules) {}

    /** The first work date (Y-m-d) read as a day, or null when none is on file. */
    public function from(): ?string
    {
        if (! $this->resolved) {
            $this->resolved = true;
            $row = $this->rules->platform(Carbon::parse(self::LAST_ROW_ON))->describe(self::CODE);

            if ($row !== null && $row['value'] === self::DAY && is_string($row['effective_from'])) {
                $this->from = $row['effective_from'];
            }
        }

        return $this->from;
    }

    /** Whether the work date (Y-m-d) is read as a day. */
    public function appliesOn(string $workDate): bool
    {
        $from = $this->from();

        return $from !== null && substr($workDate, 0, 10) >= $from;
    }

    /** Whether the record's work date (its `date`) is read as a day. */
    public function appliesTo(AttendanceRecord $record): bool
    {
        if ($record->getAttribute('tenant_id') === null || $record->date === null) {
            return false;
        }

        return $this->appliesOn($record->date->format('Y-m-d'));
    }

    /** Drops the memo, so a test or a long-lived worker sees an edit. */
    public function forget(): void
    {
        $this->resolved = false;
        $this->from = null;
    }
}
