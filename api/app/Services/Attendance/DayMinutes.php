<?php

declare(strict_types=1);

namespace App\Services\Attendance;

use App\Enums\AttendanceStatus;
use App\Models\AttendanceRecord;
use App\Models\Shift;
use Illuminate\Support\Collection;

/**
 * What a day came to, from all its records at once (AR-MIN-08, AR-MIN-09; ruled
 * by the owner through the development session on 2026-12-01, amended
 * 2026-12-02; no accountant has signed). Used for the work dates `DayReading`
 * says are read as a day, by every reader of a day's minutes, so the timesheet,
 * payroll's reconciliation, a lateness decision's cap and the screens agree.
 *
 * - R1, worked: the minutes covered by the union of the day's closed spans,
 *   less max(0, break less the gaps between sessions). The gap between two
 *   sessions counts toward the break, so a long lunch is not charged twice.
 * - R2, missed: late + early + the minutes between sessions inside the shift's
 *   window that the break does not cover. Late comes from the earliest check-in
 *   and early from the latest check-out.
 * - R3, a split shift: the scheduled gap (and a recorded absence that overlaps
 *   it) is taken from the union, a late return is late whether it is one record
 *   or two, and the time between sessions that is the scheduled gap is no
 *   missed time.
 * - R4: while any record of the day is open its early minutes are 0 and the day
 *   is not settled.
 * - R6, a record read from the check-out of an earlier work date's record that
 *   it overlaps (`$clipAt`): the overlap is counted once, there.
 * - R7: the day's shift is that of the earliest record that has one.
 * - R8: the per-record shares add up to the day: each record shows the minutes
 *   no earlier record already covers, the break taken from the earliest record
 *   first, an unspent part carried to the next.
 *
 * A day with one record reads exactly as that record always has (the engine's own late and early minutes,
 * its own worked minutes): nothing here changes it, except that on a split shift the return is judged with the
 * grace, as two records are (R3b).
 * Late and early keep the engine's rule that a record's stored status decides
 * whether it was late or left early (AR-MIN-10 is still undecided); a late
 * return to a split shift is read from the times.
 */
final class DayMinutes
{
    public function __construct(private readonly AttendanceEngine $engine) {}

    /**
     * @param  Collection<int, AttendanceRecord>  $records  the day's attended records (a punch, not voided), shift loaded, one work date
     * @param  bool  $dayOff  a rest day or a holiday: nothing is late or early
     * @param  int|null  $clipAt  a timestamp: the latest check-out of an earlier work date's record, before which this day's spans are not read
     * @return array{worked: int, late: int, early: int, missed: int, settled: bool, shares: array<int, int>, shift: Shift|null}
     */
    public function read(Collection $records, string $zone, bool $dayOff, ?int $clipAt = null): array
    {
        $records = $records->filter(fn (AttendanceRecord $r): bool => $r->check_in !== null || $r->check_out !== null)->values();
        $settled = $records->every(fn (AttendanceRecord $r): bool => $r->check_in === null || $r->check_out !== null);

        if ($records->isEmpty()) {
            return ['worked' => 0, 'late' => 0, 'early' => 0, 'missed' => 0, 'settled' => true, 'shares' => [], 'shift' => null];
        }

        $first = $this->sorted($records)->first();

        // A day of ONE record keeps the record's own worked minutes, early minutes and share on every shift
        // (AR-SPLIT-02, AR-SPLIT-05). Only its late minutes read from the times on a split shift (R3h).
        if ($records->count() === 1 && ($clipAt === null || $first->check_in === null || $clipAt <= $first->check_in->getTimestamp())) {
            $worked = $first->workedMinutes();
            $early = $this->engine->earlyMinutes($first, $zone, $dayOff);
            $late = $first->shift !== null && $first->shift->isSplit()
                ? ($dayOff ? 0 : $this->oneRecordLate($first, $zone))
                : $this->engine->lateMinutes($first, $zone, $dayOff);

            return ['worked' => $worked, 'late' => $late, 'early' => $early, 'missed' => $late + $early, 'settled' => $settled, 'shares' => [$first->id => $worked], 'shift' => $first->shift];
        }

        $sorted = $this->sorted($records);
        $shift = $sorted->first(fn (AttendanceRecord $r): bool => $r->shift !== null)?->shift;
        $workDate = $first->workDate($zone);
        $break = $shift === null ? 0 : (int) $shift->break_minutes;
        $split = $shift !== null && $shift->isSplit();

        $gap = $split ? $this->scheduledGap($shift, $workDate, $zone, $sorted) : [];

        // Closed spans, read from the clip and, on a split shift, without the absences of the
        // record's own break list that touch the gap (R3c); an open record is a point.
        $gapStart = $gapEnd = null;
        if ($split) {
            [[, $gapOut], [$gapIn]] = $shift->segmentsOn($workDate, $zone);
            $gapStart = $gapOut->getTimestamp();
            $gapEnd = $gapIn->getTimestamp();
        }
        $closed = [];
        $points = [];
        $openPresence = [];
        $spanOf = [];
        foreach ($sorted as $record) {
            $spans = $this->spans($record, $gapStart, $gapEnd, $clipAt);
            $spanOf[$record->id] = $spans['pieces'];
            array_push($closed, ...$spans['pieces']);
            if ($spans['point'] !== null) {
                $points[] = [$spans['point'], $spans['point']];
            }
            array_push($openPresence, ...$spans['open']);
        }

        $union = self::union($closed);
        $blocks = self::union([...$closed, ...$points]);
        $holes = self::holes($blocks);
        // At work: the closed spans, and an open session from its check-in on.
        $presence = self::union([...$closed, ...$openPresence]);
        // R4b: from an open check-in to the next record's check-in is neither worked nor missed;
        // on a plain shift it still counts toward the break, as a gap between sessions.
        $stretches = [];
        foreach ($points as [$at]) {
            $next = null;
            foreach ($union as [$a, $b]) {
                if ($a <= $at && $at < $b) {
                    $next = false;
                    break;
                }
                if ($a > $at) {
                    $next = $a;
                    break;
                }
            }
            if (is_int($next)) {
                $stretches[] = [$at, $next];
            }
        }

        // R3f, R3g: the return and the absence around the gap. Read on a day off too, so a share agrees with the day.
        $earliestIn = $sorted->first(fn (AttendanceRecord $r): bool => $r->check_in !== null)?->check_in->getTimestamp();
        $around = $split ? $this->aroundGap($shift, $workDate, $zone, $earliestIn, $presence) : ['late' => 0, 'parts' => []];

        // Only a hole that touches neither part of the absence around the gap counts toward the break (R3g);
        // on a split shift the stretch from an open check-in does not either.
        $creditHoles = self::subtract(self::subtract($holes, $gap), $around['parts']);
        if ($split) {
            $creditHoles = self::subtract($creditHoles, self::union($stretches));
        }

        $covered = self::seconds(self::subtract($union, $gap));
        $creditSeconds = self::seconds($creditHoles);
        $spend = max(0, $break * 60 - $creditSeconds);
        $worked = max(0, intdiv($covered - $spend, 60));

        $shares = $this->shares($sorted, $spanOf, $gap, $spend);
        if ($dayOff || $shift === null) {
            return ['worked' => $worked, 'late' => 0, 'early' => 0, 'missed' => 0, 'settled' => $settled, 'shares' => $shares, 'shift' => $shift];
        }

        $late = $this->arrival($sorted, $shift, $workDate, $zone) + $around['late'];
        $early = $settled ? $this->early($sorted, $shift, $workDate, $zone) : 0;
        $missed = $late + $early + $this->uncovered($shift, $workDate, $zone, self::subtract($holes, self::union($stretches)), $gap, $break, $around['parts']);

        return ['worked' => $worked, 'late' => $late, 'early' => $early, 'missed' => $missed, 'settled' => $settled, 'shares' => $shares, 'shift' => $shift];
    }

    /**
     * One record's covered pieces and its open point. The pieces are read from the clip and, when the gap of a
     * split shift is given, without the recorded absences that touch it (R3c, AR-SPLIT-02). On any other shift
     * an absence stays coverage (AR-MIN-04, AR-BREAK-01).
     *
     * An open record also gives the presence used to read the return: from its check-in to the end of time, less the
     * absences that touch the gap on a split shift (R3i). It is not coverage: the open record still covers nothing.
     *
     * @return array{pieces: list<array{0: int, 1: int}>, point: int|null, open: list<array{0: int, 1: int}>}
     */
    private function spans(AttendanceRecord $record, ?int $gapStart, ?int $gapEnd, ?int $clipAt): array
    {
        if ($record->check_in === null) {
            return ['pieces' => [], 'point' => null, 'open' => []];
        }
        $in = $record->check_in->getTimestamp();
        if ($record->check_out === null) {
            $open = [[$in, PHP_INT_MAX]];
            if ($gapStart !== null && $gapEnd !== null) {
                $open = self::subtract($open, self::union(AttendanceRecord::absencesIn((array) ($record->metadata ?? []), $gapStart, $gapEnd)));
            }

            return ['pieces' => [], 'point' => $in, 'open' => $open];
        }
        $out = $record->check_out->getTimestamp();
        $from = $clipAt === null ? $in : max($in, $clipAt);
        if ($out <= $from) {
            return ['pieces' => [], 'point' => null, 'open' => []];
        }

        $pieces = $gapStart === null || $gapEnd === null
            ? [[$from, $out]]
            : self::subtract([[$from, $out]], self::union(AttendanceRecord::absencesIn((array) ($record->metadata ?? []), $gapStart, $gapEnd)));

        return ['pieces' => $pieces, 'point' => null, 'open' => []];
    }

    /**
     * The late minutes of a day of one record on a split shift (R3h): the arrival, when the record is late and past
     * the grace of the segment it arrived in, plus the late return read from the times whatever the stored status.
     */
    private function oneRecordLate(AttendanceRecord $record, string $zone): int
    {
        $shift = $record->shift;
        if ($shift === null || $record->check_in === null) {
            return 0;
        }

        $workDate = $record->workDate($zone);
        [[, $gapOut], [$gapIn]] = $shift->segmentsOn($workDate, $zone);
        $spans = $this->spans($record, $gapOut->getTimestamp(), $gapIn->getTimestamp(), null);
        $presence = self::union([...$spans['pieces'], ...$spans['open']]);

        return $this->arrival(collect([$record]), $shift, $workDate, $zone)
            + $this->aroundGap($shift, $workDate, $zone, $record->check_in->getTimestamp(), $presence)['late'];
    }

    /**
     * The records by check-in, then id: the order the day's first and last are read in.
     *
     * @param  Collection<int, AttendanceRecord>  $records
     * @return Collection<int, AttendanceRecord>
     */
    private function sorted(Collection $records): Collection
    {
        return $records->sortBy(fn (AttendanceRecord $r): array => [$r->check_in?->getTimestamp() ?? PHP_INT_MAX, $r->id])->values();
    }

    /**
     * Each record's minutes that no earlier record covers, less the break taken
     * from the earliest record first (R8). Cut on running totals (R8b): record i
     * shows floor(seconds covered up to and including it, less the break taken
     * so far) less the same up to the record before, so the shares always add up
     * to the day, seconds or not.
     *
     * @param  Collection<int, AttendanceRecord>  $sorted
     * @param  array<int, list<array{0: int, 1: int}>>  $spanOf  each record's covered pieces
     * @param  list<array{0: int, 1: int}>  $gap
     * @return array<int, int>
     */
    private function shares(Collection $sorted, array $spanOf, array $gap, int $spendSeconds): array
    {
        $shares = [];
        $covered = [];
        $before = 0;

        foreach ($sorted as $record) {
            $pieces = $spanOf[$record->id] ?? [];
            if ($pieces === []) {
                $shares[$record->id] = 0;

                continue;
            }

            $covered = self::union([...$covered, ...$pieces]);
            $total = self::seconds(self::subtract($covered, $gap));
            $upTo = intdiv($total - min($spendSeconds, $total), 60);
            $shares[$record->id] = $upTo - $before;
            $before = $upTo;
        }

        return $shares;
    }

    /**
     * The scheduled gap of a split shift and every recorded absence of the
     * day's records that overlaps it (AR-SPLIT-02), as spans.
     *
     * @param  Collection<int, AttendanceRecord>  $sorted
     * @return list<array{0: int, 1: int}>
     */
    private function scheduledGap(Shift $shift, string $workDate, string $zone, Collection $sorted): array
    {
        [[, $out], [$in]] = $shift->segmentsOn($workDate, $zone);
        $gapStart = $out->getTimestamp();
        $gapEnd = $in->getTimestamp();
        $spans = [[$gapStart, $gapEnd]];

        foreach ($sorted as $record) {
            foreach (AttendanceRecord::absencesIn((array) ($record->metadata ?? []), $gapStart, $gapEnd) as $absence) {
                $spans[] = $absence;
            }
        }

        return self::union($spans);
    }

    /**
     * Late minutes of the arrival: the earliest check-in against the start of the segment it arrived in, by the
     * engine's rule that the record's stored status decides whether it was late (AR-MIN-10 is undecided). On a
     * split shift only when it is past that start plus grace (AR-SPLIT-03, AR-SPLIT-13).
     *
     * @param  Collection<int, AttendanceRecord>  $sorted
     */
    private function arrival(Collection $sorted, Shift $shift, string $workDate, string $zone): int
    {
        $earliest = $sorted->first(fn (AttendanceRecord $r): bool => $r->check_in !== null);
        if ($earliest === null || $earliest->status !== AttendanceStatus::LATE) {
            return 0;
        }

        $start = $shift->arrivalStartOn($workDate, $zone, $earliest->check_in);
        if ($shift->isSplit() && ! $earliest->check_in->gt($start->copy()->addMinutes((int) $shift->grace_minutes))) {
            return 0;
        }

        return max(0, (int) $start->diffInMinutes($earliest->check_in, false));
    }

    /**
     * The return from the gap of a split shift and the absence around it (R3f, R3g).
     *
     * The return is the start of the first session at or after `split_out_time` that follows a time not at work
     * which began before `split_in_time`; it is late when later than `split_in_time` plus grace, and then counts
     * from `split_in_time`. It is read only when the day's earliest check-in is before `split_out_time`.
     *
     * The absence around the gap runs from the end of the last coverage before `split_out_time` to the late
     * return, or to the first coverage at or after `split_in_time`. Its parts outside the scheduled gap are
     * returned: not worked, never credited to the break, never uncovered time.
     *
     * @param  list<array{0: int, 1: int}>  $presence  the time someone is at work, merged; an open session runs to the end of time
     * @return array{late: int, parts: list<array{0: int, 1: int}>}
     */
    private function aroundGap(Shift $shift, string $workDate, string $zone, ?int $earliestIn, array $presence): array
    {
        [[, $out], [$in]] = $shift->segmentsOn($workDate, $zone);
        $outAt = $out->getTimestamp();
        $inAt = $in->getTimestamp();
        if ($earliestIn === null || $earliestIn >= $outAt) {
            return ['late' => 0, 'parts' => []];
        }

        $return = null;
        $previousEnd = null;
        $lastBefore = null;
        $firstAfter = null;
        foreach ($presence as [$a, $b]) {
            if ($return === null && $previousEnd !== null && $a >= $outAt && $previousEnd < $inAt) {
                $return = $a;
            }
            $previousEnd = $b;
            if ($a < $outAt) {
                $lastBefore = max($lastBefore ?? 0, min($b, $outAt));
            }
            if ($firstAfter === null && $b > $inAt) {
                $firstAfter = max($a, $inAt);
            }
        }

        $late = $return !== null && $return > $inAt + (int) $shift->grace_minutes * 60 ? intdiv($return - $inAt, 60) : 0;
        $until = $late > 0 ? $return : $firstAfter;

        $parts = [];
        if ($lastBefore !== null && $lastBefore < $outAt) {
            $parts[] = [$lastBefore, $outAt];
        }
        if ($until !== null && $until > $inAt) {
            $parts[] = [$inAt, $until];
        }

        return ['late' => $late, 'parts' => $parts];
    }

    /**
     * Early minutes of the day: the latest check-out against the shift's end,
     * by the engine's own rule for a record (R2).
     *
     * @param  Collection<int, AttendanceRecord>  $sorted
     */
    private function early(Collection $sorted, Shift $shift, string $workDate, string $zone): int
    {
        $latest = $sorted->filter(fn (AttendanceRecord $r): bool => $r->check_out !== null)
            ->sortByDesc(fn (AttendanceRecord $r): array => [$r->check_out->getTimestamp(), $r->id])
            ->first();
        if ($latest === null) {
            return 0;
        }

        [, $shiftEnd] = $shift->windowOn($workDate, $zone);
        $left = $latest->status === AttendanceStatus::EARLY_LEAVE
            || ($latest->status === AttendanceStatus::LATE && $latest->check_out->lt($shiftEnd->copy()->subMinutes((int) $shift->early_departure_minutes)));
        if (! $left) {
            return 0;
        }

        if ($shift->isSplit()) {
            $minutes = 0;
            foreach ($shift->segmentsOn($workDate, $zone) as [$from, $to]) {
                $minutes += max(0, (int) ($latest->check_out->gt($from) ? $latest->check_out : $from)->diffInMinutes($to, false));
            }

            return $minutes;
        }

        return max(0, (int) $latest->check_out->diffInMinutes($shiftEnd, false));
    }

    /**
     * The minutes between sessions inside the shift's work segments that the
     * break does not cover (R2): not the scheduled gap of a split shift, and not
     * a late return, which is already late.
     *
     * @param  list<array{0: int, 1: int}>  $holes  the time between sessions
     * @param  list<array{0: int, 1: int}>  $gap
     * @param  list<array{0: int, 1: int}>  $parts  the absence around the gap outside the scheduled gap (R3g)
     */
    private function uncovered(Shift $shift, string $workDate, string $zone, array $holes, array $gap, int $break, array $parts): int
    {
        $window = [];
        foreach ($shift->segmentsOn($workDate, $zone) as [$from, $to]) {
            $window[] = [$from->getTimestamp(), $to->getTimestamp()];
        }

        $inside = self::subtract(self::subtract(self::intersect($holes, self::union($window)), $gap), $parts);

        return max(0, intdiv(self::seconds($inside), 60) - $break);
    }

    /**
     * Merges spans into disjoint ones in order; spans that touch are one.
     *
     * @param  list<array{0: int, 1: int}>  $spans
     * @return list<array{0: int, 1: int}>
     */
    public static function union(array $spans): array
    {
        usort($spans, static fn (array $x, array $y): int => $x[0] <=> $y[0] ?: $x[1] <=> $y[1]);

        $merged = [];
        foreach ($spans as [$a, $b]) {
            $last = count($merged) - 1;
            if ($last >= 0 && $a <= $merged[$last][1]) {
                $merged[$last][1] = max($merged[$last][1], $b);

                continue;
            }
            $merged[] = [$a, $b];
        }

        return $merged;
    }

    /**
     * The time between consecutive disjoint spans.
     *
     * @param  list<array{0: int, 1: int}>  $blocks
     * @return list<array{0: int, 1: int}>
     */
    private static function holes(array $blocks): array
    {
        $holes = [];
        for ($i = 1; $i < count($blocks); $i++) {
            if ($blocks[$i][0] > $blocks[$i - 1][1]) {
                $holes[] = [$blocks[$i - 1][1], $blocks[$i][0]];
            }
        }

        return $holes;
    }

    /**
     * $a without $b; both disjoint and in order.
     *
     * @param  list<array{0: int, 1: int}>  $a
     * @param  list<array{0: int, 1: int}>  $b
     * @return list<array{0: int, 1: int}>
     */
    public static function subtract(array $a, array $b): array
    {
        $result = [];
        foreach ($a as [$from, $to]) {
            $cursor = $from;
            foreach ($b as [$x, $y]) {
                if ($y <= $cursor || $x >= $to) {
                    continue;
                }
                if ($x > $cursor) {
                    $result[] = [$cursor, $x];
                }
                $cursor = max($cursor, $y);
            }
            if ($cursor < $to) {
                $result[] = [$cursor, $to];
            }
        }

        return $result;
    }

    /**
     * The parts of $a that are inside $b; both disjoint and in order.
     *
     * @param  list<array{0: int, 1: int}>  $a
     * @param  list<array{0: int, 1: int}>  $b
     * @return list<array{0: int, 1: int}>
     */
    private static function intersect(array $a, array $b): array
    {
        $result = [];
        foreach ($a as [$from, $to]) {
            foreach ($b as [$x, $y]) {
                $lo = max($from, $x);
                $hi = min($to, $y);
                if ($hi > $lo) {
                    $result[] = [$lo, $hi];
                }
            }
        }

        return $result;
    }

    /** @param  list<array{0: int, 1: int}>  $spans */
    private static function seconds(array $spans): int
    {
        $total = 0;
        foreach ($spans as [$a, $b]) {
            $total += $b - $a;
        }

        return $total;
    }
}
