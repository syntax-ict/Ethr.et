<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\AttendanceSource;
use App\Enums\AttendanceStatus;
use App\Services\Attendance\DayMinutes;
use App\Support\TenantTime;
use App\Traits\BelongsToTenant;
use App\Traits\HasPublicId;
use App\Traits\NeverDelete;
use Carbon\Exceptions\InvalidFormatException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property AttendanceSource $source
 * @property AttendanceStatus $status
 * @property Carbon|null $check_in
 * @property Carbon|null $check_out
 * @property Carbon|null $date
 * @property array<string, mixed>|null $metadata
 * @property Carbon|null $photo_review_started_at
 * @property Carbon|null $photo_held_at
 * @property Carbon|null $photos_deleted_at
 */
class AttendanceRecord extends Model
{
    use BelongsToTenant, HasFactory, HasPublicId, NeverDelete;

    protected $fillable = [
        'public_id',
        'tenant_id',
        'employee_id',
        'shift_id',
        'date',
        'check_in',
        'check_out',
        'source',
        'confidence_score',
        'latitude',
        'longitude',
        'geofence_verified',
        'photo_path',
        'device_id',
        'status',
        'offline_token',
        'idempotency_key',
        'metadata',
        'photo_review_started_at',
        'photo_held_at',
        'photo_held_by',
        'photo_hold_reason',
        'photos_deleted_at',
    ];

    protected $hidden = [
        'id',
        'tenant_id',
        'employee_id',
        'shift_id',
        'device_id',
        'photo_held_by',
    ];

    /**
     * A punch time is stored cut to the whole minute (AR-CLOCK-06), whichever
     * writer sets it. Only a value being set is cut: a row read from the
     * database is hydrated without this, so a record stored with seconds
     * before the rule keeps them. The caller's own instance is never changed.
     */
    public function setAttribute($key, $value)
    {
        if (($key === 'check_in' || $key === 'check_out') && $value !== null && $value !== '') {
            // A value written back unchanged is not a new punch: a row stored with seconds before the rule keeps them
            // and is not made dirty (a merge writes the survivor's own check_in back).
            $stored = $this->exists && ! $this->isDirty($key) ? $this->getOriginal($key) : null;
            if ($stored !== null && $this->asDateTime($value)->equalTo($this->asDateTime($stored))) {
                return $this;
            }

            $value = $this->asDateTime($value)->copy()->startOfMinute();
        }

        return parent::setAttribute($key, $value);
    }

    protected function casts(): array
    {
        return [
            'risk_score' => 'integer',
            'risk_reasons' => 'array',
            'source' => AttendanceSource::class,
            'status' => AttendanceStatus::class,
            'date' => 'date',
            'check_in' => 'datetime',
            'check_out' => 'datetime',
            'confidence_score' => 'integer',
            'latitude' => 'decimal:7',
            'longitude' => 'decimal:7',
            'geofence_verified' => 'boolean',
            'metadata' => 'array',
            'photo_review_started_at' => 'datetime',
            'photo_held_at' => 'datetime',
            'photos_deleted_at' => 'datetime',
        ];
    }

    /**
     * The stored selfie files: the check-in's in `photo_path`, the check-out's
     * beside it in metadata. Keyed by which punch took them.
     *
     * @return array<'check_in'|'check_out', string>
     */
    public function photoPaths(): array
    {
        $paths = [];
        if (is_string($this->photo_path) && $this->photo_path !== '') {
            $paths['check_in'] = $this->photo_path;
        }
        $checkout = $this->metadata['checkout_photo_path'] ?? null;
        if (is_string($checkout) && $checkout !== '') {
            $paths['check_out'] = $checkout;
        }

        return $paths;
    }

    /**
     * The selfies of check-outs that a return from a break undid, kept in the
     * day's breaks. Not shown with the check-in and check-out ones
     * (`photoPaths()`): they belong to retention, which must delete them.
     *
     * @return list<string>
     */
    public function breakPhotoPaths(): array
    {
        return collect((array) ($this->metadata['breaks'] ?? []))
            ->pluck('photo')
            ->filter(fn ($path) => is_string($path) && $path !== '')
            ->values()
            ->all();
    }

    /** @return BelongsTo<User, $this> */
    public function photoHolder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'photo_held_by');
    }

    /** @return BelongsTo<Employee, $this> */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    /** @return BelongsTo<Shift, $this> */
    public function shift(): BelongsTo
    {
        return $this->belongsTo(Shift::class);
    }

    public function device(): BelongsTo
    {
        return $this->belongsTo(Device::class);
    }

    public function corrections(): HasMany
    {
        return $this->hasMany(AttendanceCorrection::class);
    }

    /**
     * Attendance in the sense of AR-ABS-04 and AR-ABS-10: a record that is not
     * voided and holds a punch. One definition for payroll, the timesheet, the
     * absence report and AbsenceWindow.
     *
     * @param  Builder<AttendanceRecord>  $query
     * @return Builder<AttendanceRecord>
     */
    public function scopeAttended(Builder $query): Builder
    {
        return $query
            ->where('status', '!=', AttendanceStatus::VOIDED)
            ->where(fn (Builder $q) => $q->whereNotNull('check_in')->orWhereNotNull('check_out'));
    }

    public function workedMinutes(): int
    {
        if (! $this->check_in || ! $this->check_out) {
            return 0;
        }

        $total = $this->check_in->diffInMinutes($this->check_out);
        $breakMinutes = $this->shift?->break_minutes ?? 0;

        // A split shift also loses its gap (AR-SPLIT-02); a plain shift
        // takes the line below and nothing else.
        if ($this->shift?->isSplit()) {
            return max(0, (int) $total - $breakMinutes - $this->splitGapMinutes($this->shift));
        }

        return max(0, (int) $total - $breakMinutes);
    }

    /**
     * The recorded absences (a `breaks` out and the in that follows it) in a
     * record's metadata that overlap the span [$from, $to], as timestamp pairs,
     * not cut to anything. A record's own split gap and a day's (DayMinutes)
     * read them through here; the engine's returnFromGap() and a few other
     * readers parse `breaks` on their own (display plan 2026-12-06, section 0).
     *
     * @param  array<string, mixed>  $metadata
     * @return list<array{0: int, 1: int}>
     */
    public static function absencesIn(array $metadata, int $from, int $to): array
    {
        $absences = [];
        $open = null;
        foreach (self::breakEntries($metadata) as $entry) {
            if ($entry['type'] === 'out') {
                $open = $entry['at'];
            } elseif ($entry['type'] === 'in' && $open !== null) {
                if ($open < $to && $entry['at'] > $from) {
                    $absences[] = [$open, $entry['at']];
                }
                $open = null;
            }
        }

        return $absences;
    }

    /**
     * The usable entries of a record's `breaks`, in stored order: those that
     * are arrays with both a type and a moment. `type` is the stored one when
     * it is a string and '' otherwise (neither is `out` or `in`).
     *
     * @param  array<string, mixed>  $metadata
     * @return list<array{type: string, at: int}>
     */
    private static function breakEntries(array $metadata): array
    {
        $entries = [];
        foreach ((array) ($metadata['breaks'] ?? []) as $entry) {
            if (! is_array($entry) || ! isset($entry['at'], $entry['type'])) {
                continue;
            }

            $entries[] = [
                'type' => is_string($entry['type']) ? $entry['type'] : '',
                'at' => Carbon::parse((string) $entry['at'])->getTimestamp(),
            ];
        }

        return $entries;
    }

    /**
     * The moment of a trailing `out` with no `in` after it (a terminal's break
     * button pressed and not yet answered), or null.
     *
     * @param  array<string, mixed>  $metadata
     */
    private static function unpairedOut(array $metadata): ?int
    {
        $open = null;
        foreach (self::breakEntries($metadata) as $entry) {
            if ($entry['type'] === 'out') {
                $open = $entry['at'];
            } elseif ($entry['type'] === 'in') {
                $open = null;
            }
        }

        return $open;
    }

    /**
     * When the person was at work, as recorded: check-in to check-out less
     * every recorded absence (gap or tea break, on any shift), each absence cut
     * to the record's own span. Display only; pay is AR-MIN-04 and AR-SPLIT-02
     * (AR-SPLIT-16). An open record's last span has `out` null, unless a break
     * `out` is still waiting for its `in`, which ends it. An orphan check-out
     * is one span with `in` null. No punches, no spans. A voided record reads
     * as it was punched. A check-out that is not after the check-in leaves
     * no span (and so no segment times), never an error. A recorded absence whose end is not after its start, or whose
     * time cannot be read, is ignored here; pay's own readers are unchanged.
     *
     * @return list<array{in: string|null, out: string|null}>
     */
    public function presenceSpans(): array
    {
        $spans = [];
        foreach ($this->spanStamps() as [$from, $to]) {
            $spans[] = [
                'in' => $from === null ? null : Carbon::createFromTimestamp($from, 'UTC')->toIso8601String(),
                'out' => $to === PHP_INT_MAX ? null : Carbon::createFromTimestamp($to, 'UTC')->toIso8601String(),
            ];
        }

        return $spans;
    }

    /**
     * The recorded absences of a record that has a check-in, as the display
     * reads them: the pairs absencesIn() gives, each cut to the record's own
     * span, those that are empty or inverted after cutting dropped, not merged.
     * A break time that cannot be read means no recorded absence at all (this
     * is display; absencesIn() itself still throws for its other callers).
     *
     * @return list<array{0: int, 1: int}>
     */
    private function recordedAbsences(): array
    {
        $in = $this->check_in->getTimestamp();
        $to = $this->check_out?->getTimestamp() ?? PHP_INT_MAX;

        try {
            $pairs = self::absencesIn((array) ($this->metadata ?? []), $in, $to);
        } catch (InvalidFormatException) {
            return [];
        }

        $cut = [];
        foreach ($pairs as [$from, $until]) {
            $from = max($from, $in);
            $until = min($until, $to);
            if ($until > $from) {
                $cut[] = [$from, $until];
            }
        }

        return $cut;
    }

    /**
     * The same spans as timestamps; a null `in` is an orphan check-out, and an
     * open end is PHP_INT_MAX.
     *
     * @return list<array{0: int|null, 1: int}>
     */
    private function spanStamps(): array
    {
        $in = $this->check_in?->getTimestamp();
        $out = $this->check_out?->getTimestamp();

        if ($in === null) {
            return $out === null ? [] : [[null, $out]];
        }

        $to = $out ?? PHP_INT_MAX;
        $spans = DayMinutes::subtract([[$in, $to]], DayMinutes::union($this->recordedAbsences()));

        // An open record whose last break `out` has no `in` yet is away, not
        // present: its last span ends there. On a closed record the trailing
        // `out` is ignored, as absencesIn ignores it.
        try {
            $waiting = $out === null ? self::unpairedOut((array) ($this->metadata ?? [])) : null;
        } catch (InvalidFormatException) {
            $waiting = null;
        }
        if ($waiting !== null && $waiting > $in) {
            $spans = array_values(array_filter(
                array_map(static fn (array $span): array => [$span[0], min($span[1], $waiting)], $spans),
                static fn (array $span): bool => $span[1] > $span[0],
            ));
        }

        return $spans;
    }

    /**
     * On a split shift, the recorded spans assigned to its two scheduled
     * segments (AR-SPLIT-16): first in and out, second in and out. Null when
     * the record is voided, its shift is not loaded (never lazy-loaded here),
     * the shift is missing or not split, or it has no punch. A segment time
     * with nothing recorded is null, never a guessed time.
     *
     * The return from the gap is picked as AttendanceEngine::returnFromGap()
     * picks it, from the paired absences (the earliest end of one that began
     * before `split_in_time` and ended at or after `split_out_time`), so the
     * second in is the instant the late return is measured from.
     *
     * @return array{first_in: string|null, first_out: string|null, second_in: string|null, second_out: string|null}|null
     */
    public function segmentTimes(): ?array
    {
        if ($this->status === AttendanceStatus::VOIDED || ! $this->relationLoaded('shift')) {
            return null;
        }

        $shift = $this->shift;
        if ($shift === null || $shift->trashed() || ! $shift->isSplit()) {
            return null;
        }

        $spans = $this->spanStamps();
        if ($spans === []) {
            return null;
        }

        $zone = $this->tenantZone();
        [[, $gapStart], [$gapEnd]] = $shift->segmentsOn($this->workDate($zone), $zone);
        $gapStart = $gapStart->getTimestamp();
        $gapEnd = $gapEnd->getTimestamp();

        $firstIn = $firstOut = $secondIn = $secondOut = null;
        $last = $spans[array_key_last($spans)][1];
        $lastOut = $last === PHP_INT_MAX ? null : $last;

        if ($this->check_in === null) {
            // Only the check-out is known.
            if ($last <= $gapEnd) {
                $firstOut = $last;
            } else {
                $secondOut = $last;
            }
        } elseif ($this->check_in->getTimestamp() >= $gapStart) {
            $secondIn = $this->check_in->getTimestamp();
            $secondOut = $lastOut;
        } else {
            $checkIn = $this->check_in->getTimestamp();
            $firstIn = $checkIn;

            $return = null;
            foreach ($this->recordedAbsences() as $pair) {
                if ($pair[0] < $gapEnd && $pair[1] >= $gapStart && ($return === null || $pair[1] < $return[1])) {
                    $return = $pair;
                }
            }

            if ($return !== null) {
                $secondIn = $return[1];
                $firstOut = $return[0] > $checkIn ? $return[0] : null;
                $secondOut = $lastOut;
            } elseif ($lastOut !== null) {
                if ($lastOut <= $gapEnd) {
                    $firstOut = $lastOut;
                } else {
                    $secondOut = $lastOut;
                }
            }
        }

        $format = static fn (?int $t): ?string => $t === null ? null : Carbon::createFromTimestamp($t, 'UTC')->toIso8601String();

        return [
            'first_in' => $format($firstIn),
            'first_out' => $format($firstOut),
            'second_in' => $format($secondIn),
            'second_out' => $format($secondOut),
        ];
    }

    /**
     * The minutes of this record's span that a split shift does not pay: the
     * union of the scheduled gap and every recorded absence (a `breaks` out
     * and its in) that overlaps it, cut to the record's own check-in and
     * check-out, so a record that does not span the gap loses none of it
     * (AR-SPLIT-02). Reads the loaded shift and the record's metadata only;
     * the zone is the cached per-tenant one `overtimeWindow()` uses.
     */
    private function splitGapMinutes(Shift $shift): int
    {
        $zone = $this->tenantZone();
        [[, $out], [$in]] = $shift->segmentsOn($this->workDate($zone), $zone);
        $gapStart = $out->getTimestamp();
        $gapEnd = $in->getTimestamp();

        $spans = [[$gapStart, $gapEnd], ...self::absencesIn((array) ($this->metadata ?? []), $gapStart, $gapEnd)];

        $from = $this->check_in->getTimestamp();
        $to = $this->check_out->getTimestamp();
        $clipped = [];
        foreach ($spans as [$a, $b]) {
            $a = max($a, $from);
            $b = min($b, $to);
            if ($b > $a) {
                $clipped[] = [$a, $b];
            }
        }
        usort($clipped, static fn (array $x, array $y): int => $x[0] <=> $y[0]);

        $seconds = 0;
        $reach = null;
        foreach ($clipped as [$a, $b]) {
            if ($reach !== null && $a < $reach) {
                $a = $reach;
            }
            if ($b > $a) {
                $seconds += $b - $a;
                $reach = $b;
            }
        }

        return intdiv($seconds, 60);
    }

    /**
     * @param  array{0: Carbon, 1: Carbon}|null  $span  the group's, as for overtimeWindow()
     */
    public function overtimeMinutes(?array $span = null): int
    {
        $window = $this->overtimeWindow($span);

        return $window === null ? 0 : (int) $window[0]->diffInMinutes($window[1]);
    }

    /**
     * The whole span worked, for a day with no scheduled hours (a weekly rest
     * day or a public holiday), where all of it is paid as overtime.
     *
     * `$span` is the first check-in and last check-out of the group of
     * overlapping records this one carries (AR-OT-14), or of a record read from
     * the check-out of an earlier day's (R6): the window is that span, not the
     * record's own.
     *
     * @param  array{0: Carbon, 1: Carbon}|null  $span
     * @return array{0: Carbon, 1: Carbon}|null
     */
    public function workedWindow(?array $span = null): ?array
    {
        $in = $span[0] ?? $this->check_in;
        $out = $span[1] ?? $this->check_out;

        if (! $in || ! $out || $out->lte($in)) {
            return null;
        }

        $zone = $this->tenantZone();

        return [$in->copy()->setTimezone($zone), $out->copy()->setTimezone($zone)];
    }

    /**
     * The worked-past-shift-end interval that counts as overtime, or null when
     * there is none. Single source of truth for both the total OT minutes and
     * the per-type (day/night, holiday) classification done in payroll.
     *
     * The window starts at the later of the shift's end and the check-in
     * (rule AR-OT-01, BASELINE 25br): a record that begins after the shift's
     * end earns the time it worked, not the gap between the shift's end and
     * its own start. Before this, a 17:45 to 20:00 record on a shift ending
     * 17:30 was paid 150 minutes where 135 were worked.
     *
     * `$span` is the group's, as for workedWindow().
     *
     * @param  array{0: Carbon, 1: Carbon}|null  $span
     * @return array{0: Carbon, 1: Carbon}|null [start, end]
     */
    public function overtimeWindow(?array $span = null): ?array
    {
        // The punches first: an open record has no overtime, and asking for
        // its shift first loaded one per row. The intelligence screen lists
        // open records (missing punches) without the shift, so with any open
        // check-in it answered 500 under strict loading and ran a query per
        // row in production.
        if (! $this->check_in || ! $this->check_out || ! $this->shift) {
            return null;
        }

        // Shift times are wall-clock times in the tenant's zone. On the UTC
        // clock a 23:30 Addis shift end was 02:30 the next morning, so
        // overtime almost never started; and payroll splits the window into
        // day and night hours by its clock, so the window is returned in the
        // tenant's zone too (attendance QA A1).
        $zone = $this->tenantZone();
        [, $shiftEnd] = $this->shift->windowOn($this->workDate($zone), $zone);

        $checkIn = ($span[0] ?? $this->check_in)->copy()->setTimezone($zone);
        $checkOut = ($span[1] ?? $this->check_out)->copy()->setTimezone($zone);
        $start = $checkIn->gt($shiftEnd) ? $checkIn : $shiftEnd;

        if ($checkOut->gt($start)) {
            return [$start, $checkOut];
        }

        return null;
    }

    /**
     * The day this record's shift is worked (Y-m-d): its `date`, which is the
     * tenant's calendar day of the check-in or, for a late arrival on an
     * overnight shift, the day before (ShiftMatcher::forPunch). A date any
     * further from the check-in is from before 2026-10-12, when records were
     * dated on the UTC clock; the check-in's own day is used for those.
     */
    public function workDate(string $zone): string
    {
        $checkInDay = $this->check_in?->copy()->setTimezone($zone)->format('Y-m-d');
        $date = $this->date?->format('Y-m-d');

        if ($checkInDay === null) {
            return (string) $date;
        }

        $dayBefore = Carbon::parse($checkInDay)->subDay()->format('Y-m-d');

        return $date === $checkInDay || $date === $dayBefore ? $date : $checkInDay;
    }

    /** @var array<int, string> tenant id => zone, for the life of the request */
    private static array $zones = [];

    /**
     * The owning tenant's zone. Cached per tenant: payroll asks every record
     * of a period, and the tenant is the same for all of them.
     */
    private function tenantZone(): string
    {
        // Read raw: the property is typed as an int, but a record built in
        // memory (the classifier's unit tests) has no tenant at all.
        $tenantId = $this->getAttribute('tenant_id');

        if (! is_int($tenantId)) {
            return TenantTime::DEFAULT_ZONE;
        }

        return self::$zones[$tenantId] ??= TenantTime::zone(Tenant::query()->find($tenantId));
    }
}
