<?php

declare(strict_types=1);

namespace App\Services\Payroll;

use App\Models\AttendanceRecord;
use Closure;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Which attendance records must not pay overtime because another record
 * already covers the same hours. Two records whose [check_in, check_out]
 * intervals strictly overlap are one shift recorded twice (a device punch and
 * a phone punch, a resent batch); overlap is transitive, and the longest of a
 * group pays (the lowest id on a tie). One ending exactly when the next
 * starts is not an overlap, so a split day pays both records in full.
 *
 * That is the reading of a work date before `attendance.day_reading` says
 * `day` (2027-01-01). From that date `dayPlan()` reads the records of one work
 * date as a group with a carrier rated with the group's span, and a record
 * overlapping an earlier work date's record is read from that record's
 * check-out (AR-OT-14, R5 and R6).
 */
final class OverlappingAttendance
{
    /**
     * @param  Collection<int, AttendanceRecord>  $records  records with both punches, none voided
     * @return array<int, int> id of each record that pays nothing => id of the record kept for its group
     */
    public static function skipped(Collection $records): array
    {
        // Each record's punches are read once: an Eloquent date attribute is
        // parsed again on every access, and a sort reads them O(n log n) times.
        $spans = [];
        foreach ($records as $record) {
            if ($record->check_in !== null && $record->check_out !== null) {
                $spans[] = [$record->check_in->getTimestamp(), $record->check_out->getTimestamp(), $record->id];
            }
        }
        usort($spans, fn (array $a, array $b) => [$a[0], $a[1], $a[2]] <=> [$b[0], $b[1], $b[2]]);

        $groups = [];
        $current = [];
        $groupEnd = null;

        foreach ($spans as $span) {
            if ($current !== [] && $span[0] < $groupEnd) {
                $current[] = $span;
                $groupEnd = max($groupEnd, $span[1]);

                continue;
            }

            if (count($current) > 1) {
                $groups[] = $current;
            }
            $current = [$span];
            $groupEnd = $span[1];
        }
        if (count($current) > 1) {
            $groups[] = $current;
        }

        $skipped = [];
        foreach ($groups as $group) {
            // The longest pays; the lowest id on a tie.
            usort($group, fn (array $a, array $b) => [$b[1] - $b[0], $a[2]] <=> [$a[1] - $a[0], $b[2]]);
            $kept = array_shift($group);
            foreach ($group as $loser) {
                $skipped[$loser[2]] = $kept[2];
            }
        }

        return $skipped;
    }

    /**
     * The plan for the work dates read as a day (AR-OT-14; ruled by the owner
     * through the development session on 2026-12-01, amended 2026-12-02; no
     * accountant has signed).
     *
     * Records of one work date whose punches strictly overlap (transitively)
     * are a group. Its carrier is the longest record that has a shift, then the
     * earliest check-in, then the lowest id; with no shift among them the longest
     * of all, by the same order. The carrier is rated with the group's first
     * check-in and last check-out (`spans`) and the others pay nothing
     * (`skipped`, each naming the carrier). A record whose times overlap an
     * EARLIER work date's record is read from that record's last check-out
     * (R6): it is `clipped` (named after the record it was read from), and
     * `spans` carries its shortened span; when nothing is left of it, it pays
     * nothing and is `skipped`.
     *
     * Every record of the window is looked at for the clip, whatever its own
     * work date's reading; only a record whose work date `$reads` as a day is
     * planned. The others are the old reading's (`skipped()`).
     *
     * @param  Collection<int, AttendanceRecord>  $records  records with both punches, none voided, the shift loaded
     * @param  Closure(AttendanceRecord): bool  $reads  whether the record's work date is read as a day
     * @return array{skipped: array<int, int>, spans: array<int, array{0: Carbon, 1: Carbon}>, clipped: array<int, int>}
     */
    public static function dayPlan(Collection $records, Closure $reads): array
    {
        $byDate = [];
        foreach ($records as $record) {
            if ($record->check_in === null || $record->check_out === null || $record->date === null) {
                continue;
            }
            $byDate[$record->date->format('Y-m-d')][] = [
                'id' => (int) $record->id,
                'in' => $record->check_in->getTimestamp(),
                'out' => $record->check_out->getTimestamp(),
                'shift' => $record->shift !== null,
                'reads' => $reads($record),
            ];
        }
        ksort($byDate);

        $skipped = [];
        $spans = [];
        $clipped = [];
        $reach = null;
        $holder = null;

        foreach ($byDate as $items) {
            // Read in one order whatever the query returned: the record named on a tie is the earliest check-in, then the lowest id.
            usort($items, static fn (array $a, array $b): int => [$a['in'], $a['id']] <=> [$b['in'], $b['id']]);

            $live = [];
            foreach ($items as $item) {
                if (! $item['reads']) {
                    continue;
                }
                if ($reach !== null && $reach >= $item['out']) {
                    $skipped[$item['id']] = $holder;

                    continue;
                }
                if ($reach !== null && $reach > $item['in']) {
                    $clipped[$item['id']] = $holder;
                    $item['in'] = $reach;
                }
                $live[] = $item;
            }

            usort($live, static fn (array $a, array $b): int => [$a['in'], $a['out'], $a['id']] <=> [$b['in'], $b['out'], $b['id']]);

            $group = [];
            $groupEnd = null;
            foreach ([...$live, null] as $item) {
                if ($item !== null && $group !== [] && $item['in'] < $groupEnd) {
                    $group[] = $item;
                    $groupEnd = max($groupEnd, $item['out']);

                    continue;
                }

                if ($group !== []) {
                    self::settle($group, $skipped, $spans, $clipped);
                }
                $group = $item === null ? [] : [$item];
                $groupEnd = $item['out'] ?? null;
            }

            // R6b: only a record of a work date read as a day is read from; a pair whose earlier record is
            // before the date is the earlier reading's (`skipped()`).
            foreach ($items as $item) {
                if ($item['reads'] && ($reach === null || $item['out'] > $reach)) {
                    $reach = $item['out'];
                    $holder = $item['id'];
                }
            }
        }

        return ['skipped' => $skipped, 'spans' => $spans, 'clipped' => $clipped];
    }

    /**
     * One group of a work date: a lone record keeps its (possibly clipped)
     * span; of several, the carrier takes the group's span and the rest are
     * skipped.
     *
     * @param  list<array{id: int, in: int, out: int, shift: bool, reads: bool}>  $group
     * @param  array<int, int>  $skipped
     * @param  array<int, array{0: Carbon, 1: Carbon}>  $spans
     * @param  array<int, int>  $clipped
     */
    private static function settle(array $group, array &$skipped, array &$spans, array $clipped): void
    {
        if (count($group) === 1) {
            if (isset($clipped[$group[0]['id']])) {
                $spans[$group[0]['id']] = [Carbon::createFromTimestampUTC($group[0]['in']), Carbon::createFromTimestampUTC($group[0]['out'])];
            }

            return;
        }

        $candidates = array_values(array_filter($group, static fn (array $m): bool => $m['shift']));
        $candidates = $candidates === [] ? $group : $candidates;
        usort($candidates, static fn (array $a, array $b): int => [$b['out'] - $b['in'], $a['in'], $a['id']] <=> [$a['out'] - $a['in'], $b['in'], $b['id']]);
        $carrier = $candidates[0]['id'];

        $spans[$carrier] = [
            Carbon::createFromTimestampUTC(min(array_column($group, 'in'))),
            Carbon::createFromTimestampUTC(max(array_column($group, 'out'))),
        ];
        foreach ($group as $member) {
            if ($member['id'] !== $carrier) {
                $skipped[$member['id']] = $carrier;
            }
        }
    }
}
