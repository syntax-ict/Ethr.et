<?php

declare(strict_types=1);

namespace Tests\Accuracy\Oracle;

use DateTimeZone;

/**
 * The day reading of AR-MIN-08, AR-MIN-09, AR-MIN-13 to AR-MIN-16, AR-OT-14 and
 * AR-SPLIT-14: the minutes of one work date read as one day and not record by
 * record. It is used only for a work date on or after the date in
 * `attendance.day_reading` (AR-MIN-19); earlier dates are read by CaseAdapter as
 * AR-MIN-18 says. Written from the register alone. Whole minutes throughout:
 * moments are seconds, and every punch was cut to the minute where it entered.
 *
 * A record here is `['in' => int, 'out' => ?int, 'absences' => list<array{0: int, 1: int}>]`, with `in`
 * already read from an earlier-dated record's check-out where AR-MIN-17 says so.
 */
final class DayReader
{
    /**
     * @param  array<int, array<string, mixed>>  $mine  the work date's records, keyed by index, earliest check-in first
     * @param  array<string, mixed>|null  $shift  the day's shift (AR-MIN-15): every record of a case has the same one
     * @return array{worked: int, late: int|NoOpinion, early: int|NoOpinion, missed: int|NoOpinion, settled: bool, share: array<int, int>, overtime: array<string, int>, perRecordOvertime: array<int, array<string, int>>, countedOn: array<int, int|null>}
     */
    public static function read(string $date, string $class, array $mine, ?array $shift, DateTimeZone $tz, Rater $rater, Readings $readings, Trace $trace): array
    {
        $trace->decided('AR-MIN-19');
        $breakMinutes = $shift === null ? 0 : $shift['break'];

        // Spans that cover time: a closed record with a span, less, on a split shift only, its own recorded absences
        // that touch the scheduled gap (AR-SPLIT-14, the ones AR-SPLIT-02 subtracts). Every other absence stays
        // coverage (AR-MIN-04, AR-BREAK-01). An open record covers nothing (AR-MIN-05, AR-MIN-14).
        $scheduledGap = $shift === null ? null : Shifts::gap($shift, $date, $tz);
        $spans = [];
        $segments = [];
        $open = false;
        foreach ($mine as $i => $r) {
            if ($r['out'] === null) {
                $open = true;
            } elseif ($r['out'] > $r['in']) {
                $spans[$i] = [$r['in'], $r['out']];
                $touching = [];
                foreach ($r['absences'] ?? [] as [$from, $to]) {
                    if ($scheduledGap !== null && $from < $scheduledGap[1] && $to > $scheduledGap[0]) {
                        $touching[] = [$from, $to];
                    }
                }
                $segments[$i] = self::subtract([[$r['in'], $r['out']]], $touching);
            }
        }
        if ($open) {
            $trace->decided('AR-MIN-14');
        }

        $covered = self::union(array_merge([], ...array_values($segments)));
        // AR-MIN-14: the check-in of an open record closes the gap before it, and it covers nothing, so it enters here
        // as a point that ends a gap and no more. The stretch from an open check-in to the next session is a gap for
        // the break and is not missed time (R4b): it is kept in $gaps and left out of $missedGaps.
        $anchors = [];
        foreach ($segments as $pieces) {
            foreach ($pieces as $piece) {
                $anchors[] = [$piece[0], $piece[1], false];
            }
        }
        foreach ($mine as $r) {
            if ($r['out'] === null) {
                $anchors[] = [$r['in'], $r['in'], true];
            }
        }
        usort($anchors, static fn (array $a, array $b): int => [$a[0], $a[1]] <=> [$b[0], $b[1]]);
        $gaps = [];
        $missedGaps = [];
        $reached = null;
        $reachedByOpen = false;
        foreach ($anchors as [$from, $to, $isOpen]) {
            if ($reached !== null && $from > $reached) {
                $gaps[] = [$reached, $from];
                if (! $reachedByOpen) {
                    $missedGaps[] = [$reached, $from];
                }
            }
            if ($reached === null || $to >= $reached) {
                $reachedByOpen = $isOpen;
            }
            $reached = max($reached ?? $to, $to);
        }

        // AR-SPLIT-14: the scheduled gap, and every absence that overlaps it, as AR-SPLIT-02 has it, clipped to what the spans cover.
        $deduct = [];
        // AR-SPLIT-14: the scheduled gap is never a gap between sessions for the break; the break is taken once on top of it.
        // Nor is the absence around the gap: its parts outside the gap are not credited to the break either.
        $around = $scheduledGap === null ? [] : self::around($mine, $anchors, $missedGaps, $scheduledGap, $shift['grace'] * 60);
        $gapMinutes = intdiv(self::length($scheduledGap === null ? $gaps : self::subtract($gaps, [$scheduledGap, ...$around])), 60);
        if ($scheduledGap !== null) {
            $trace->decided('AR-SPLIT-14');
            $pieces = [$scheduledGap];
            foreach ($mine as $r) {
                foreach ($r['absences'] ?? [] as [$from, $to]) {
                    if ($from < $scheduledGap[1] && $to > $scheduledGap[0]) {
                        $pieces[] = [$from, $to];
                    }
                }
            }
            $deduct = self::intersect(self::union($pieces), $covered);
        }

        // AR-MIN-08 and AR-MIN-09: the union once, the break once, the gaps count toward it, never below zero.
        $trace->decided('AR-MIN-08');
        $trace->decided('AR-MIN-09');
        $unspent = max(0, $breakMinutes - $gapMinutes);
        $worked = max(0, intdiv(self::length($covered) - self::length($deduct), 60) - $unspent);
        if ($shift === null) {
            $trace->implemented('AR-MIN-05');
        }

        // AR-MIN-16: from the earliest check-in, the minutes not covered before, the unspent break taken first from the earliest.
        $share = [];
        $before = [];
        $breakLeft = $unspent;
        foreach ($mine as $i => $r) {
            if (! isset($spans[$i])) {
                $share[$i] = 0;

                continue;
            }
            $fresh = self::subtract(self::subtract($segments[$i], $before), $deduct);
            $minutes = intdiv(self::length($fresh), 60);
            $take = min($breakLeft, $minutes);
            $share[$i] = $minutes - $take;
            $breakLeft -= $take;
            $before = self::union([...$before, ...$segments[$i]]);
        }
        $trace->decided('AR-MIN-16');

        [$late, $early, $missed] = self::lateEarlyMissed($date, $class, $mine, $open, $gaps, $missedGaps, $around, $shift, $tz, $readings, $trace, $breakMinutes);
        [$overtime, $perRecord, $countedOn] = self::overtime($date, $class, $mine, $spans, $shift, $tz, $rater, $trace);

        return [
            'worked' => $worked,
            'late' => $late,
            'early' => $early,
            'missed' => $missed,
            'settled' => ! $open,
            'share' => $share,
            'overtime' => $overtime,
            'perRecordOvertime' => $perRecord,
            'countedOn' => $countedOn,
        ];
    }

    /**
     * AR-MIN-13, AR-MIN-14 and AR-SPLIT-14: the day's late from its earliest check-in, early from its latest check-out,
     * and what was missed. Zero on a day off (AR-MIN-06) and with no shift (AR-SHIFT-06).
     *
     * @param  array<int, array<string, mixed>>  $mine
     * @param  list<array{0: int, 1: int}>  $gaps  between sessions, the stretch after an open record included
     * @param  list<array{0: int, 1: int}>  $missedGaps  the same without the stretch after an open record (R4b)
     * @param  list<array{0: int, 1: int}>  $around  the parts of the absence around the gap that lie outside it (AR-SPLIT-14)
     * @param  array<string, mixed>|null  $shift
     * @return array{0: int|NoOpinion, 1: int|NoOpinion, 2: int|NoOpinion}
     */
    private static function lateEarlyMissed(string $date, string $class, array $mine, bool $open, array $gaps, array $missedGaps, array $around, ?array $shift, DateTimeZone $tz, Readings $readings, Trace $trace, int $breakMinutes): array
    {
        if ($class === 'not_employed') {
            $why = new NoOpinion('not employed on this date');

            return [$why, $why, $why];
        }
        if ($mine === []) {
            $why = new NoOpinion('no record on this date');

            return [$why, $why, $why];
        }
        if ($shift === null) {
            $trace->decided('AR-SHIFT-06');

            return [0, 0, new NoOpinion('no shift, so no window to be missed from')];
        }
        $dayOff = in_array($class, ['holiday', 'rest_day'], true) || ($class === 'on_leave' && $readings->flag('leave_day_off'));
        if ($dayOff) {
            $trace->implemented('AR-MIN-06');

            return [0, 0, 0];
        }

        [$start, $end] = Shifts::window($shift, $date, $tz);
        $grace = $shift['grace'] * 60;
        $first = min(array_map(static fn (array $r): int => $r['in'], $mine));
        $outs = array_filter(array_map(static fn (array $r): ?int => $r['out'], $mine), static fn (?int $o): bool => $o !== null);
        // AR-MIN-14: while a record is open the day's early minutes are 0.
        $last = $open || $outs === [] ? null : max($outs);
        $trace->decided('AR-MIN-13');

        $splitGap = Shifts::gap($shift, $date, $tz);
        if ($splitGap === null) {
            $late = $first > $start + $grace ? intdiv($first - $start, 60) : 0;
            $early = 0;
            if ($last !== null) {
                $short = intdiv($end - $last, 60);
                $early = $short > $shift['early'] ? $short : 0;
            }
            $uncovered = intdiv(self::length(self::intersect($missedGaps, [[$start, $end]])), 60);

            return [$late, $early, $late + $early + max(0, $uncovered - $breakMinutes)];
        }

        // AR-SPLIT-14: arrival (AR-SPLIT-03) plus a late return (AR-SPLIT-04), and early as AR-SPLIT-05.
        [$splitOut, $splitIn] = $splitGap;
        $segment = $first >= $splitOut ? $splitIn : $start;
        $late = $first > $segment + $grace ? intdiv($first - $segment, 60) : 0;
        if ($first < $splitOut) {
            $back = self::returnFromGap($mine, $missedGaps, $splitGap);
            if ($back !== null && $back > $splitIn + $grace) {
                $late += intdiv($back - $splitIn, 60);
            }
        }
        $early = 0;
        if ($last !== null && $last < $end - $shift['early'] * 60) {
            foreach ([[$start, $splitOut], [$splitIn, $end]] as [$from, $to]) {
                $early += max(0, intdiv($to - max($from, $last), 60));
            }
        }

        // AR-SPLIT-14: U is the uncovered time between sessions inside the two halves of the shift that touches
        // neither the scheduled gap nor either part of the absence around it (the late return is in `late`).
        $uncovered = self::subtract(self::intersect($missedGaps, [[$start, $splitOut], [$splitIn, $end]]), $around);

        return [$late, $early, $late + $early + max(0, intdiv(self::length($uncovered), 60) - $breakMinutes)];
    }

    /**
     * AR-SPLIT-14, the return: the start of the first session at or after split_out that follows a time not at work
     * which began before split_in (for one record, the first `in` of its breaks that AR-SPLIT-04 reads). Sessions
     * include the check-in of an open record, which ends the stretch before it. The stretch that starts at an open check-in is not a
     * return (AR-MIN-14): the caller passes the gaps without it. Read only for a day whose earliest
     * check-in is before split_out (the caller's test).
     *
     * @param  array<int, array<string, mixed>>  $mine
     * @param  list<array{0: int, 1: int}>  $gaps
     * @param  array{0: int, 1: int}  $splitGap
     */
    private static function returnFromGap(array $mine, array $gaps, array $splitGap): ?int
    {
        [$splitOut, $splitIn] = $splitGap;
        $returns = $gaps;
        foreach ($mine as $r) {
            foreach ($r['absences'] ?? [] as [$from, $to]) {
                $returns[] = [$from, $to];
            }
        }
        $back = null;
        foreach ($returns as [$from, $to]) {
            if ($to >= $splitOut && $from < $splitIn && ($back === null || $to < $back)) {
                $back = $to;
            }
        }

        return $back;
    }

    /**
     * AR-SPLIT-14, the absence around the gap, less the gap itself: from the end of the last coverage (or open
     * check-in) before split_out, up to split_out; and from split_in to the late return, or to the first coverage at
     * or after split_in when there is none. Empty when the day's earliest check-in is not before split_out.
     *
     * @param  array<int, array<string, mixed>>  $mine
     * @param  list<array{0: int, 1: int, 2: bool}>  $anchors  coverage pieces and open check-ins, sorted
     * @param  list<array{0: int, 1: int}>  $gaps
     * @param  array{0: int, 1: int}  $splitGap
     * @return list<array{0: int, 1: int}>
     */
    private static function around(array $mine, array $anchors, array $gaps, array $splitGap, int $grace): array
    {
        [$splitOut, $splitIn] = $splitGap;
        if ($mine === [] || min(array_map(static fn (array $r): int => $r['in'], $mine)) >= $splitOut) {
            return [];
        }
        $from = null;
        foreach ($anchors as [$start, $end]) {
            if ($start < $splitOut) {
                $from = max($from ?? PHP_INT_MIN, min($end, $splitOut));
            }
        }
        if ($from === null) {
            return [];
        }
        $to = self::returnFromGap($mine, $gaps, $splitGap);
        if ($to === null || $to <= $splitIn + $grace) {
            $to = null;
            foreach ($anchors as [$start, $end, $isOpen]) {
                $reach = $isOpen ? ($start >= $splitIn ? $start : null) : ($end > $splitIn ? max($start, $splitIn) : null);
                if ($reach !== null && ($to === null || $reach < $to)) {
                    $to = $reach;
                }
            }
        }

        return array_values(array_filter([[$from, $splitOut], [$splitIn, max($splitIn, $to ?? $splitIn)]], static fn (array $v): bool => $v[1] > $v[0]));
    }

    /**
     * AR-OT-14: records of the date whose spans overlap, directly or through others, are one group; the group's span
     * is rated once, on its carrier: the longest span, then the earliest check-in, then the lowest id.
     *
     * @param  array<int, array<string, mixed>>  $mine
     * @param  array<int, array{0: int, 1: int}>  $spans
     * @param  array<string, mixed>|null  $shift
     * @return array{0: array<string, int>, 1: array<int, array<string, int>>, 2: array<int, int|null>}
     */
    private static function overtime(string $date, string $class, array $mine, array $spans, ?array $shift, DateTimeZone $tz, Rater $rater, Trace $trace): array
    {
        $trace->decided('AR-OT-14');
        $trace->decided('AR-OT-07');

        $group = [];
        foreach (array_keys($spans) as $i) {
            $group[$i] = $i;
        }
        $root = static function (int $i) use (&$group): int {
            while ($group[$i] !== $i) {
                $i = $group[$i];
            }

            return $i;
        };
        foreach (array_keys($spans) as $a) {
            foreach (array_keys($spans) as $b) {
                if ($a < $b && $spans[$a][0] < $spans[$b][1] && $spans[$b][0] < $spans[$a][1]) {
                    $group[$root($b)] = $root($a);
                }
            }
        }
        $members = [];
        foreach (array_keys($spans) as $i) {
            $members[$root($i)][] = $i;
        }

        $places = array_flip(array_keys($mine));
        $total = [];
        $perRecord = array_fill_keys(array_keys($mine), []);
        $countedOn = array_fill_keys(array_keys($mine), null);

        foreach ($members as $ids) {
            $carrier = $ids[0];
            foreach ($ids as $i) {
                $length = $spans[$i][1] - $spans[$i][0];
                $best = $spans[$carrier][1] - $spans[$carrier][0];
                if ($length > $best || ($length === $best && ($spans[$i][0] < $spans[$carrier][0] || ($spans[$i][0] === $spans[$carrier][0] && $i < $carrier)))) {
                    $carrier = $i;
                }
            }
            $from = min(array_map(static fn (int $i): int => $spans[$i][0], $ids));
            $to = max(array_map(static fn (int $i): int => $spans[$i][1], $ids));
            $buckets = $rater->rate($from, $to, $shift, $date, $class, $tz)['overtime'];

            $perRecord[$carrier] = $buckets;
            foreach ($buckets as $kind => $minutes) {
                $total[$kind] = ($total[$kind] ?? 0) + $minutes;
            }
            foreach ($ids as $i) {
                if ($i !== $carrier) {
                    $countedOn[$i] = $places[$carrier] + 1;
                }
            }
        }

        return [$total, $perRecord, $countedOn];
    }

    // -- sets of moments: sorted lists of [from, to) -------------------------

    /**
     * @param  list<array{0: int, 1: int}>  $intervals
     * @return list<array{0: int, 1: int}>
     */
    private static function union(array $intervals): array
    {
        $intervals = array_values(array_filter($intervals, static fn (array $v): bool => $v[1] > $v[0]));
        usort($intervals, static fn (array $a, array $b): int => $a <=> $b);
        $merged = [];
        foreach ($intervals as [$from, $to]) {
            $last = count($merged) - 1;
            if ($last >= 0 && $from <= $merged[$last][1]) {
                $merged[$last][1] = max($merged[$last][1], $to);
            } else {
                $merged[] = [$from, $to];
            }
        }

        return $merged;
    }

    /**
     * @param  list<array{0: int, 1: int}>  $a
     * @param  list<array{0: int, 1: int}>  $b
     * @return list<array{0: int, 1: int}>
     */
    private static function intersect(array $a, array $b): array
    {
        $out = [];
        foreach ($a as [$f1, $t1]) {
            foreach ($b as [$f2, $t2]) {
                $from = max($f1, $f2);
                $to = min($t1, $t2);
                if ($to > $from) {
                    $out[] = [$from, $to];
                }
            }
        }

        return self::union($out);
    }

    /**
     * @param  list<array{0: int, 1: int}>  $a
     * @param  list<array{0: int, 1: int}>  $b
     * @return list<array{0: int, 1: int}>
     */
    private static function subtract(array $a, array $b): array
    {
        $out = self::union($a);
        foreach (self::union($b) as [$from, $to]) {
            $next = [];
            foreach ($out as [$f, $t]) {
                if ($to <= $f || $from >= $t) {
                    $next[] = [$f, $t];

                    continue;
                }
                if ($from > $f) {
                    $next[] = [$f, $from];
                }
                if ($to < $t) {
                    $next[] = [$to, $t];
                }
            }
            $out = $next;
        }

        return $out;
    }

    /** @param list<array{0: int, 1: int}> $intervals */
    private static function length(array $intervals): int
    {
        $seconds = 0;
        foreach (self::union($intervals) as [$from, $to]) {
            $seconds += $to - $from;
        }

        return $seconds;
    }
}
