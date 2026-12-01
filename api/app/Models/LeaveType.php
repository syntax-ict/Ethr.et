<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\AccrualType;
use App\Traits\BelongsToTenant;
use App\Traits\HasPublicId;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/** @property AccrualType $accrual_type */
class LeaveType extends Model
{
    use BelongsToTenant, HasFactory, HasPublicId, SoftDeletes;

    protected $fillable = [
        'public_id',
        'tenant_id',
        'name',
        'name_am',
        'code',
        'kind',
        'default_days',
        'accrual_type',
        'carry_forward',
        'max_carry_days',
        'seniority_every_years',
        'seniority_extra_days',
        'seniority_first_step_after_years',
        'requires_approval',
        'requires_attachment',
        'min_notice_days',
        'max_consecutive',
        'counts_calendar_days',
        'follows_art85',
        'is_paid',
        'is_active',
        'gender_restriction',
        'sort_order',
    ];

    protected $hidden = [
        'id',
        'tenant_id',
    ];

    protected function casts(): array
    {
        return [
            'accrual_type' => AccrualType::class,
            'default_days' => 'decimal:1',
            'max_carry_days' => 'decimal:1',
            'seniority_every_years' => 'integer',
            'seniority_extra_days' => 'decimal:1',
            'seniority_first_step_after_years' => 'integer',
            'seniority_first_step_history' => 'array',
            'carry_forward' => 'boolean',
            'requires_approval' => 'boolean',
            'requires_attachment' => 'boolean',
            'min_notice_days' => 'integer',
            'max_consecutive' => 'integer',
            'counts_calendar_days' => 'boolean',
            'follows_art85' => 'boolean',
            'is_paid' => 'boolean',
            'is_active' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    public const KIND_LEAVE = 'leave';

    public const KIND_DUTY = 'duty';

    public const KIND_EXCUSED = 'excused';

    /** @var list<string> */
    public const KINDS = [self::KIND_LEAVE, self::KIND_DUTY, self::KIND_EXCUSED];

    /** The column's default, so a type created in this request has its kind before it is reloaded. */
    protected $attributes = [
        'kind' => self::KIND_LEAVE,
        'seniority_first_step_after_years' => 0,
    ];

    /** Time off, as opposed to a trip or an excused absence. Counted as leave taken. */
    public function isLeave(): bool
    {
        return ($this->kind ?? self::KIND_LEAVE) === self::KIND_LEAVE;
    }

    /**
     * Whether a request must fit in the employee's balance.
     *
     * Duty and excused days draw on nothing. Nor does an unpaid type that
     * grants no days: an unpaid day costs the organisation nothing, so there
     * is nothing to run out of. The catalog's `unpaid` type is exactly that
     * (0 days), and until 2026-10-27 every request for it was refused as
     * "insufficient balance" unless HR first adjusted the balance by hand. An
     * unpaid type someone gave a day count keeps it as a cap.
     */
    public function limitedByBalance(): bool
    {
        if (! $this->isLeave()) {
            return false;
        }

        return $this->is_paid || (float) $this->default_days > 0;
    }

    /**
     * Which completed year earns the first seniority step, for the entitlement
     * of leave year `$leaveYear` (LVR-ENT-03): 0 is one step after every
     * `seniority_every_years` completed years (the more generous reading), 1 is
     * the law's, one step for every additional period after the first year
     * (Proclamation 1156/2019 Art. 77(1)).
     *
     * `seniority_first_step_after_years` is the reading shown on the form: the
     * one in force, or the one that applies from the next leave year once a move
     * is pending. `seniority_first_step_history` is null until the first move; it
     * then lists `{from_year, value}` entries in ascending order, the first at
     * `from_year` 0 holding the reading the type began with. The reading for a
     * leave year is the value of the latest entry whose `from_year` is not after
     * it, so a year already paid is read as it was paid, however many moves
     * followed.
     */
    public function seniorityFirstStepFor(int $leaveYear): int
    {
        $reading = (int) $this->seniority_first_step_after_years;

        foreach ($this->seniorityHistory() as $entry) {
            if ($entry['from_year'] <= $leaveYear) {
                $reading = $entry['value'];
            }
        }

        return $reading;
    }

    /**
     * The history as a clean ascending list; empty when no move was ever made.
     *
     * @return list<array{from_year: int, value: int}>
     */
    public function seniorityHistory(): array
    {
        $history = $this->getAttribute('seniority_first_step_history');
        if (! is_array($history)) {
            return [];
        }

        $entries = [];
        foreach ($history as $entry) {
            if (is_array($entry) && isset($entry['from_year'], $entry['value'])) {
                $entries[] = ['from_year' => (int) $entry['from_year'], 'value' => (int) $entry['value']];
            }
        }
        usort($entries, fn (array $x, array $y): int => $x['from_year'] <=> $y['from_year']);

        return $entries;
    }

    /**
     * Moves the type to another reading from leave year `$currentYear + 1`. A
     * second move in the same year replaces the pending one; a move back to the
     * reading in force removes it. Does not save.
     */
    public function moveSeniorityFirstStep(int $reading, int $currentYear): void
    {
        $history = $this->seniorityHistory();
        if ($history === []) {
            // The reading the type has had so far is the stored one.
            $history = [['from_year' => 0, 'value' => (int) $this->seniority_first_step_after_years]];
        }

        // Anything pending (from a year after this one) is replaced.
        $history = array_values(array_filter($history, fn (array $entry): bool => $entry['from_year'] <= $currentYear));
        $this->setAttribute('seniority_first_step_history', $history);
        $inForce = $this->seniorityFirstStepFor($currentYear);

        if ($reading !== $inForce) {
            $history[] = ['from_year' => $currentYear + 1, 'value' => $reading];
        }

        $this->seniority_first_step_after_years = $reading;
        $this->setAttribute('seniority_first_step_history', $this->collapsed($history));
    }

    /**
     * After the organisation's leave year calendar changed (Gregorian and
     * Ethiopian numbers differ by about 7 or 8): the history is in the old
     * calendar's years, so it is reduced to the reading in force now, and a move
     * still pending is entered again for the new calendar's next leave year.
     * Does not save.
     */
    public function rebaseSeniorityHistory(int $oldCurrentYear, int $newCurrentYear): void
    {
        if ($this->seniorityHistory() === []) {
            return;
        }

        $inForce = $this->seniorityFirstStepFor($oldCurrentYear);
        $shown = (int) $this->seniority_first_step_after_years;
        $history = [['from_year' => 0, 'value' => $inForce]];
        if ($shown !== $inForce) {
            $history[] = ['from_year' => $newCurrentYear + 1, 'value' => $shown];
        }

        $this->setAttribute('seniority_first_step_history', $this->collapsed($history));
    }

    /**
     * A history that is only the starting reading says nothing: null.
     *
     * @param  list<array{from_year: int, value: int}>  $history
     * @return list<array{from_year: int, value: int}>|null
     */
    private function collapsed(array $history): ?array
    {
        return count($history) <= 1 ? null : $history;
    }

    public function leaveRequests(): HasMany
    {
        return $this->hasMany(LeaveRequest::class);
    }

    public function leaveBalances(): HasMany
    {
        return $this->hasMany(LeaveBalance::class);
    }

    public function isAvailableForGender(?string $gender): bool
    {
        if ($this->gender_restriction === null) {
            return true;
        }

        return $this->gender_restriction === $gender;
    }

    /**
     * A stable, visually distinct colour for calendar blocks and legends.
     *
     * There is no stored colour column on leave types, so the colour is
     * derived deterministically from the immutable `code` — the same type
     * always renders the same colour, and custom tenant types get a distinct
     * colour without any configuration.
     */
    public function calendarColor(): string
    {
        $palette = [
            '#0F4C75', // deep teal-blue
            '#059669', // green
            '#D97706', // amber
            '#DC2626', // red
            '#7C3AED', // violet
            '#0284C7', // info blue
            '#DB2777', // pink
            '#4B5563', // slate
        ];

        $key = (string) ($this->code ?? $this->name ?? '');

        return $palette[crc32($key) % count($palette)];
    }
}
