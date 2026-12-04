<?php

declare(strict_types=1);

namespace App\Services\Attendance;

use App\Models\AttendanceRecord;
use Illuminate\Support\Collection;

/**
 * The lateness minutes payroll deducts: what the approved lateness decisions
 * written on the records come to (`metadata.pay_deduct_minutes`), and, from the
 * work date `DayReading` says is read as a day, at most the day's missed
 * minutes as they read when asked (R2b; ruled by the owner through the
 * development session on 2026-12-02; no accountant has signed): the deduction
 * for a day is min(the sum of its decisions, its missed minutes). A decision
 * that fitted when it was approved can stop fitting when a later entry fills
 * the day's gap; payroll then deducts what the day still misses, and says so.
 *
 * Before the date the figure is the plain sum, as ever.
 */
final class DecidedLateness
{
    public function __construct(
        private readonly DayReading $reading,
        private readonly DayLatenessCap $cap,
    ) {}

    /**
     * @param  array<string, int>  $missedByDate  the day's missed minutes, for the work dates the caller already read (Y-m-d => minutes); the rest are read together, in one batch
     * @param  Collection<int, AttendanceRecord>  $records  one person's records with a decision on them (not voided, `pay_deduct_minutes` present), with id, tenant_id, employee_id, date and metadata
     * @return array{minutes: int, corrections: list<string>, capped_days: list<array{date: string, decided: int, missed: int, deducted: int}>}
     */
    public function of(Collection $records, array $missedByDate = []): array
    {
        $minutes = 0;
        $corrections = [];
        $days = [];

        foreach ($records as $record) {
            $decided = (int) ($record->metadata['pay_deduct_minutes'] ?? 0);
            if (is_string($record->metadata['lateness_correction_id'] ?? null)) {
                $corrections[] = $record->metadata['lateness_correction_id'];
            }

            if (! $this->reading->appliesTo($record)) {
                $minutes += $decided;

                continue;
            }

            $date = $record->date->format('Y-m-d');
            $days[$date]['decided'] = ($days[$date]['decided'] ?? 0) + $decided;
            $days[$date]['record'] ??= $record;
        }

        ksort($days);
        $unread = array_values(array_diff(array_keys($days), array_keys($missedByDate)));
        if ($unread !== []) {
            $any = $days[$unread[0]]['record'];
            $missedByDate += $this->cap->missedOnDays((int) $any->tenant_id, (int) $any->employee_id, $unread);
        }

        $capped = [];
        foreach ($days as $date => $day) {
            $missed = $missedByDate[$date];
            $deducted = min($day['decided'], $missed);
            $minutes += $deducted;
            if ($deducted < $day['decided']) {
                $capped[] = ['date' => $date, 'decided' => $day['decided'], 'missed' => $missed, 'deducted' => $deducted];
            }
        }

        return ['minutes' => $minutes, 'corrections' => $corrections, 'capped_days' => $capped];
    }
}
