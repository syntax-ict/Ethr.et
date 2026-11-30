<?php

declare(strict_types=1);

namespace App\Models;

use App\Traits\BelongsToTenant;
use App\Traits\HasPublicId;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

class Shift extends Model
{
    use BelongsToTenant, HasFactory, HasPublicId, SoftDeletes;

    protected $fillable = [
        'public_id',
        'tenant_id',
        'name',
        'name_am',
        'start_time',
        'end_time',
        'split_out_time',
        'split_in_time',
        'crosses_midnight',
        'grace_minutes',
        'early_departure_minutes',
        'break_minutes',
        'working_days',
        'is_default',
        'is_active',
    ];

    protected $hidden = [
        'id',
        'tenant_id',
    ];

    protected function casts(): array
    {
        return [
            'crosses_midnight' => 'boolean',
            'grace_minutes' => 'integer',
            'early_departure_minutes' => 'integer',
            'break_minutes' => 'integer',
            'is_default' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    /**
     * `crosses_midnight` is read from the times, never trusted as typed. The
     * flag was an independent input, so a 22:00-06:00 shift saved without it
     * was read as ending at 06:00 the same morning by the engine and payroll
     * while MyShiftService, which also looked at the times, disagreed.
     */
    protected static function booted(): void
    {
        static::saving(function (Shift $shift): void {
            $shift->crosses_midnight = $shift->crossesMidnight();
        });
    }

    /** An end at or before the start is on the next day. */
    public function crossesMidnight(): bool
    {
        return substr((string) $this->end_time, 0, 5) <= substr((string) $this->start_time, 0, 5);
    }

    /**
     * The shift's start and end when worked on $date (Y-m-d), as instants in
     * $zone. The one place a shift's times become moments: lateness, early
     * departure, overtime and the punch assistant all ask this, so they agree
     * about the day a night shift ends.
     *
     * @return array{0: Carbon, 1: Carbon}
     */
    public function windowOn(string $date, string $zone): array
    {
        $start = Carbon::parse($date.' '.substr((string) $this->start_time, 0, 5), $zone);
        $end = Carbon::parse($date.' '.substr((string) $this->end_time, 0, 5), $zone);

        if ($this->crossesMidnight()) {
            $end->addDay();
        }

        return [$start, $end];
    }

    /**
     * A second work segment is set: both of its columns are. One alone is
     * ignored, so a half-saved row reads as the plain shift it was before.
     */
    public function isSplit(): bool
    {
        return $this->split_out_time !== null && $this->split_in_time !== null;
    }

    /**
     * Whether a check-out at this moment, on this work date, is a midday one:
     * from the first segment's end less the early-departure minutes up to the
     * second segment's start, so the person is going to the gap (AR-SPLIT-06).
     * False on a plain shift.
     */
    public function isMiddayCheckOutAt(CarbonInterface $at, string $date, string $zone): bool
    {
        if (! $this->isSplit()) {
            return false;
        }

        [[, $out], [$in]] = $this->segmentsOn($date, $zone);

        return $at->gte($out->copy()->subMinutes((int) $this->early_departure_minutes))
            && $at->lte($in);
    }

    /**
     * The work segments of $date as instants in $zone: one element equal to
     * `windowOn()` for a plain shift, two for a split shift (start to split
     * out, split in to end). A split time at or before the shift's start on
     * the clock is on the next day when the shift crosses midnight.
     *
     * @return list<array{0: Carbon, 1: Carbon}>
     */
    public function segmentsOn(string $date, string $zone): array
    {
        [$start, $end] = $this->windowOn($date, $zone);

        if (! $this->isSplit()) {
            return [[$start, $end]];
        }

        $out = $this->splitInstant($date, (string) $this->split_out_time, $zone);
        $in = $this->splitInstant($date, (string) $this->split_in_time, $zone);

        return [[$start, $out], [$in, $end]];
    }

    /** The unpaid minutes between the two segments on $date; 0 for a plain shift. */
    public function gapMinutesOn(string $date, string $zone): int
    {
        if (! $this->isSplit()) {
            return 0;
        }

        [[, $out], [$in]] = $this->segmentsOn($date, $zone);

        return max(0, (int) $out->diffInMinutes($in));
    }

    /**
     * The start of the segment a check-in at $at arrives in: the shift's start,
     * or for a split shift the second segment's start when $at is at or after
     * the first one's end (AR-SPLIT-03). A plain shift answers `windowOn()`'s
     * start, as before.
     */
    public function arrivalStartOn(string $date, string $zone, CarbonInterface $at): Carbon
    {
        if (! $this->isSplit()) {
            return $this->windowOn($date, $zone)[0];
        }

        [[$start, $out], [$in]] = $this->segmentsOn($date, $zone);

        return $at->gte($out) ? $in : $start;
    }

    /**
     * The minutes this shift schedules on $date: the window between its start
     * and end, less the break the shift deducts from worked time
     * (`AttendanceRecord::workedMinutes` takes the same break off) and less
     * the gap between the segments of a split shift. The one answer for
     * "scheduled hours", so the timesheet's figure and a person's worked
     * minutes are measured the same way.
     */
    public function scheduledMinutesOn(string $date, string $zone): int
    {
        [$start, $end] = $this->windowOn($date, $zone);

        return max(0, (int) $start->diffInMinutes($end) - (int) $this->break_minutes - $this->gapMinutesOn($date, $zone));
    }

    private function splitInstant(string $date, string $time, string $zone): Carbon
    {
        $instant = Carbon::parse($date.' '.substr($time, 0, 5), $zone);

        if ($this->crossesMidnight() && substr($time, 0, 5) <= substr((string) $this->start_time, 0, 5)) {
            $instant->addDay();
        }

        return $instant;
    }

    /** @return HasMany<ShiftAssignment, $this> */
    public function assignments(): HasMany
    {
        return $this->hasMany(ShiftAssignment::class);
    }

    public function attendanceRecords(): HasMany
    {
        return $this->hasMany(AttendanceRecord::class);
    }

    public function workingDaysArray(): array
    {
        return array_map('intval', explode(',', $this->working_days));
    }

    /**
     * `working_days` holds ISO day numbers (1 = Monday … 7 = Sunday), as the
     * shift forms write them. This took a bare int and had no caller; Carbon's
     * `dayOfWeek` is 0-6 with Sunday 0, so passing it would never have matched
     * Sunday. It takes the date now, and payroll uses it to find rest days.
     */
    public function isWorkingDay(CarbonInterface $date): bool
    {
        return in_array($date->dayOfWeekIso, $this->workingDaysArray(), true);
    }
}
