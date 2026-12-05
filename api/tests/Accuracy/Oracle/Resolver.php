<?php

declare(strict_types=1);

namespace Tests\Accuracy\Oracle;

use DateTimeZone;

/**
 * Register sections 5 to 7: the ordered punches of one person in, the records
 * that exist and each punch's outcome out. One person, one organisation. Every
 * Undecided rule it meets is read through the Readings it was given.
 *
 * A record is an array: in, out (null while open), method, wd (work date),
 * conflict, breaks (list of 'out' and 'in'), auto.
 */
final class Resolver
{
    private const MERGE = 300;           // AR-DAY-03/04/06: 5 minutes

    private const MAX_BREAK = 180 * 60;  // AR-BREAK-01/02

    private const MAX_OPEN = 14 * 3600;  // AR-NIGHT-02/04

    private const CLOSE_AFTER_END = 6 * 3600; // AR-NIGHT-02/03

    private const AUTO_MAX_AGE = 2 * 86400; // AR-AUTO-02

    /** @var list<array<string, mixed>> */
    private array $records = [];

    /** @var list<string|null> */
    private array $outcomes = [];

    /** @var array<string, true> */
    private array $keys = [];

    /** @var array<string, Trace> by work date */
    private array $traces = [];

    /** @param array<string, mixed>|null $shift */
    public function __construct(
        private readonly ?array $shift,
        private readonly DateTimeZone $tz,
        private readonly Readings $readings,
        private readonly ?string $termination = null,
    ) {}

    /**
     * @param  array{type: string, method: string, ts?: int, in?: int, out?: int, key?: string}  $punch
     */
    public function punch(array $punch): void
    {
        $key = $punch['key'] ?? null;
        if ($key !== null && isset($this->keys[$key])) {
            $this->outcomes[] = 'duplicate';

            return;
        }

        // AR-DAY-10: nothing dated after the termination date is recorded.
        $dated = Calendar::localDate($punch['ts'] ?? $punch['in'], $this->tz);
        if ($this->termination !== null && $dated > $this->termination) {
            $this->hit($dated, 'AR-DAY-10');
            $this->outcomes[] = 'refused:employee_has_left';

            return;
        }

        $outcome = match ($punch['type']) {
            'in' => $this->checkIn($punch['ts'], $punch['method']),
            'out' => $this->checkOut($punch['ts']),
            'auto' => $this->automatic($punch['ts'], $punch['method']),
            'manual' => $this->manual($punch['in'], $punch['out'], $punch['method']),
        };

        if ($key !== null) {
            $this->keys[$key] = true;
            $this->hit($this->workDateOf($punch['ts'] ?? $punch['in']), 'AR-DAY-01');
        }
        $this->outcomes[] = $outcome;
    }

    /** AR-AUTO-01 and AR-AUTO-02: the job runs once, at `$runAt`. */
    public function runAutoCheckout(int $minutesAfterEnd, int $runAt): void
    {
        if ($this->shift === null) {
            return;
        }

        foreach ($this->records as $i => $r) {
            if ($r['out'] !== null) {
                continue;
            }
            $end = $this->shiftEnd($r['wd']);
            // AR-AUTO-02, AR-NIGHT-05: a check-in at or after the end is not closed.
            $afterEnd = $r['in'] >= $end;
            if ($afterEnd || ! $this->readings->atMost($runAt - $r['in'], self::AUTO_MAX_AGE) || $runAt < $end + $minutesAfterEnd * 60) {
                continue;
            }
            $this->records[$i]['out'] = $end;
            $this->records[$i]['auto'] = true;
            $this->hit($r['wd'], 'AR-AUTO-01');
            $this->hit($r['wd'], 'AR-AUTO-02');
        }
    }

    /** @return list<array<string, mixed>> */
    public function records(): array
    {
        return $this->records;
    }

    /** @return list<string|null> null where the register gives no outcome. */
    public function outcomes(): array
    {
        return $this->outcomes;
    }

    public function conflicts(): int
    {
        return count(array_filter($this->records, static fn (array $r): bool => $r['conflict']));
    }

    /** @return array<string, Trace> */
    public function traces(): array
    {
        return $this->traces;
    }

    // -- punches ---------------------------------------------------------

    private function checkIn(int $ts, string $method): ?string
    {
        $wd = $this->workDateOf($ts);
        $this->hit($wd, 'AR-CLOCK-02');

        // AR-DAY-09: only a record of this very work date can be open for it.
        $open = $this->openOn($wd, $ts);
        if ($open !== null) {
            $r = $this->records[$open];

            // AR-DAY-02: a duplicate is a tap by the same method in the same cut minute as one that method
            // already made on the day's record, whichever tap opened it or survived a merge.
            foreach ($r['taps'] as [$tapMethod, $tapTs]) {
                if ($tapMethod === $method && $tapTs === $ts) {
                    $this->hit($wd, 'AR-DAY-02');

                    return 'duplicate';
                }
            }

            if ($this->readings->atMost(abs($ts - $r['in']), self::MERGE)) {
                // AR-DAY-03: within 5 minutes it is one arrival: the earliest check-in is kept, no new record.
                $this->hit($wd, 'AR-DAY-03');
                $this->records[$open]['in'] = min($r['in'], $ts);
                $this->records[$open]['taps'][] = [$method, $ts];

                return null;
            }

            // Answered "already checked in", more than 5 minutes after the record's check-in: not an arrival, so
            // it is not remembered and a check-out in its minute is a departure (AR-DAY-16).
            $this->hit($wd, 'AR-DAY-02');

            return 'duplicate';
        }
        $this->hit($wd, 'AR-DAY-09');

        $closed = $this->lastClosedOn($wd);
        if ($closed !== null) {
            $gap = $ts - $this->records[$closed]['out'];
            $beforeEnd = $this->shift === null || $ts < $this->shiftEnd($wd);
            if ($this->shift === null) {
                $this->hit($wd, 'AR-BREAK-04');
            }
            // AR-SPLIT-07: on a split shift the limit grows by the absence that falls inside the gap.
            $limit = self::MAX_BREAK + $this->absenceInGap($wd, $this->records[$closed]['out'], $ts);
            if ($limit > self::MAX_BREAK) {
                $this->hit($wd, 'AR-SPLIT-07');
            }
            if ($gap >= 0 && $this->readings->atMost($gap, $limit) && $beforeEnd) {
                $this->hit($wd, 'AR-BREAK-01');
                $this->records[$closed]['absences'][] = [$this->records[$closed]['out'], $ts];
                $this->records[$closed]['out'] = null;
                $this->records[$closed]['taps'][] = [$method, $ts];
                $this->records[$closed]['breaks'][] = 'out';
                $this->records[$closed]['breaks'][] = 'in';

                return 'ok';
            }
            $this->hit($wd, 'AR-BREAK-02');
        }

        $this->add($ts, null, $method, $wd, $this->hasRecordOn($wd));

        return 'ok';
    }

    private function checkOut(int $ts): string
    {
        $wd = $this->workDateOf($ts);
        $open = $this->openForCheckOut($ts, $wd);
        if ($open !== null) {
            // AR-DAY-16: a check-out in the same cut minute as any arrival tap the open record carries (its own
            // check-in, a tap merged or repeated within 5 minutes of it, a return from a break) is a double
            // tap, not a departure: answered as a duplicate, the record stays open.
            $minutes = [$this->records[$open]['in']];
            foreach ($this->records[$open]['taps'] as [, $tapTs]) {
                $minutes[] = $tapTs;
            }
            if (in_array($ts, $minutes, true)) {
                $this->hit($this->records[$open]['wd'], 'AR-DAY-16');

                return 'duplicate';
            }

            $this->hit($this->records[$open]['wd'], 'AR-NIGHT-02');
            $this->records[$open]['out'] = $ts;

            return 'ok';
        }

        // AR-AUTO-03: the person's own later check-out replaces an automatic one, unless a later record exists (AR-AUTO-04 c).
        foreach ($this->records as $i => $r) {
            if ($r['auto'] && $ts > $r['out'] && ! $this->laterRecordExists($r) && ($r['wd'] >= $wd || $this->withinCloseWindow($r, $ts))) {
                $this->hit($r['wd'], 'AR-AUTO-03');
                $this->records[$i]['out'] = $ts;
                $this->records[$i]['auto'] = false;

                return 'ok';
            }
        }

        foreach ($this->records as $r) {
            if ($r['out'] !== null && $ts - $r['out'] >= 0 && $this->readings->atMost($ts - $r['out'], self::MERGE)) {
                $this->hit($r['wd'], 'AR-DAY-04');

                return 'duplicate';
            }
        }
        $this->hit($wd, 'AR-DAY-05');

        return 'refused:no_open_check_in';
    }

    private function automatic(int $ts, string $method): ?string
    {
        $wd = $this->workDateOf($ts);

        $open = $this->latestOpen($ts);
        if ($open !== null) {
            $r = $this->records[$open];
            if ($r['wd'] >= $wd) {
                $this->hit($r['wd'], 'AR-DAY-06');
                if ($this->readings->atMost($ts - $r['in'], self::MERGE)) {
                    return 'duplicate';
                }
                $this->records[$open]['out'] = $ts;

                return 'ok';
            }

            // Yesterday's open record. AR-NIGHT-03 needs a shift end; with no shift the 14 hours of
            // AR-NIGHT-02 decide, as for a check-out (AR-NIGHT-05, ruled 2026-12-01).
            $closes = $this->shift !== null
                ? $this->readings->inside($ts - $this->shiftEnd($r['wd']), self::CLOSE_AFTER_END)
                : $this->readings->inside($ts - $r['in'], self::MAX_OPEN);
            if ($closes) {
                $this->hit($r['wd'], 'AR-NIGHT-03');
                $this->records[$open]['out'] = $ts;

                return 'ok';
            }

            return $this->checkIn($ts, $method);
        }

        // AR-AUTO-04 a: an Automatic punch after an automatic check-out replaces it, inside the window of
        // AR-AUTO-04 b (6 hours after the shift's end, inclusive). An automatic check-out is not a punch,
        // so AR-DAY-04's 5 minutes do not apply to it. Not when a later record exists (c).
        if ($this->shift !== null) {
            foreach ($this->records as $i => $r) {
                if ($r['auto'] && $ts > $r['out'] && ! $this->laterRecordExists($r)
                    && $this->readings->inside($ts - $this->shiftEnd($r['wd']), self::CLOSE_AFTER_END)) {
                    $this->hit($r['wd'], 'AR-AUTO-04');
                    $this->records[$i]['out'] = $ts;
                    $this->records[$i]['auto'] = false;

                    return 'ok';
                }
            }
        }

        foreach ($this->records as $r) {
            if ($r['out'] !== null && $ts - $r['out'] >= 0 && $this->readings->atMost($ts - $r['out'], self::MERGE)) {
                $this->hit($r['wd'], 'AR-DAY-04');

                return 'duplicate';
            }
        }
        $this->hit($wd, 'AR-DAY-06');

        return $this->checkIn($ts, $method);
    }

    private function manual(int $in, int $out, string $method): ?string
    {
        // AR-NIGHT-04: more than 14 hours is refused, exactly 14 is not.
        if ($out - $in > self::MAX_OPEN) {
            $this->hit($this->workDateOf($in), 'AR-NIGHT-04');

            return 'refused:span_too_long';
        }

        $wd = $this->workDateOf($in);
        $this->hit($wd, 'AR-NIGHT-04');

        foreach ($this->records as $i => $r) {
            if ($r['wd'] !== $wd) {
                continue;
            }
            if ($this->nearExisting($r, $in)) {
                $this->hit($wd, 'AR-DAY-03');
                $this->records[$i]['in'] = min($r['in'], $in);
                $this->records[$i]['out'] = $r['out'] === null ? $out : max($r['out'], $out);

                return null;
            }
        }

        $this->hit($wd, 'AR-DAY-07');
        $this->add($in, $out, $method, $wd, $this->hasRecordOn($wd));

        return null;
    }

    /**
     * AR-DAY-08: whether a manual entry is within 5 minutes of the record. The
     * 5 minutes are between the entry's check-in and the record's check-in
     * only; the entry's check-out and the record's check-out are not measured.
     * Of several records within 5 minutes the first is taken: no rule says which.
     *
     * @param  array<string, mixed>  $r
     */
    private function nearExisting(array $r, int $in): bool
    {
        return $this->readings->atMost(abs($r['in'] - $in), self::MERGE);
    }

    // -- helpers ---------------------------------------------------------

    private function hit(string $workDate, string $rule): void
    {
        ($this->traces[$workDate] ??= new Trace)->decided($rule);
    }

    /** AR-NIGHT-01 and AR-SHIFT-05. */
    private function workDateOf(int $ts): string
    {
        $date = Calendar::localDate($ts, $this->tz);
        if ($this->shift !== null && $this->shift['crosses'] && Calendar::secondOfDay($ts, $this->tz) < $this->shift['end']) {
            $this->hit(Calendar::addDays($date, -1), 'AR-NIGHT-01');

            return Calendar::addDays($date, -1);
        }

        return $date;
    }

    private function shiftEnd(string $workDate): int
    {
        return Shifts::window($this->shift, $workDate, $this->tz)[1];
    }

    /** The latest record of work date `$wd` that is open at `$ts`. */
    private function openOn(string $wd, int $ts): ?int
    {
        foreach ($this->openIndexes($ts) as $i) {
            if ($this->records[$i]['wd'] === $wd) {
                return $i;
            }
        }

        return null;
    }

    /**
     * The open record a check-out at `$ts` closes: one of its own work date, or
     * yesterday's inside the closing window (AR-NIGHT-02). A same-date record
     * has no limit; the windows are about yesterday's.
     */
    private function openForCheckOut(int $ts, string $wd): ?int
    {
        foreach ($this->openIndexes($ts) as $i) {
            $r = $this->records[$i];
            if ($r['wd'] >= $wd || $this->withinCloseWindow($r, $ts)) {
                return $i;
            }
        }

        return null;
    }

    /** @param array<string, mixed> $r */
    private function withinCloseWindow(array $r, int $ts): bool
    {
        if ($this->readings->inside($ts - $r['in'], self::MAX_OPEN)) {
            return true;
        }

        return $this->shift !== null
            && $this->shift['crosses']
            && $this->readings->inside($ts - $this->shiftEnd($r['wd']), self::CLOSE_AFTER_END);
    }

    /** @return list<int> open records started at or before `$ts`, latest first. */
    private function openIndexes(int $ts): array
    {
        $indexes = [];
        foreach ($this->records as $i => $r) {
            if ($r['out'] === null && $r['in'] <= $ts) {
                $indexes[] = $i;
            }
        }
        usort($indexes, fn (int $a, int $b): int => $this->records[$b]['in'] <=> $this->records[$a]['in']);

        return $indexes;
    }

    private function latestOpen(int $ts): ?int
    {
        return $this->openIndexes($ts)[0] ?? null;
    }

    private function lastClosedOn(string $wd): ?int
    {
        $best = null;
        foreach ($this->records as $i => $r) {
            if ($r['wd'] === $wd && $r['out'] !== null && ($best === null || $r['out'] > $this->records[$best]['out'])) {
                $best = $i;
            }
        }

        return $best;
    }

    /** @param array<string, mixed> $r */
    private function laterRecordExists(array $r): bool
    {
        foreach ($this->records as $other) {
            if ($other['in'] > $r['in']) {
                return true;
            }
        }

        return false;
    }

    /** Seconds of the absence from `$from` to `$to` that fall inside the split shift's gap (AR-SPLIT-07); 0 with no second segment. */
    private function absenceInGap(string $wd, int $from, int $to): int
    {
        $gap = $this->shift === null ? null : Shifts::gap($this->shift, $wd, $this->tz);

        return $gap === null ? 0 : max(0, min($to, $gap[1]) - max($from, $gap[0]));
    }

    private function hasRecordOn(string $wd): bool
    {
        foreach ($this->records as $r) {
            if ($r['wd'] === $wd) {
                return true;
            }
        }

        return false;
    }

    private function add(int $in, ?int $out, string $method, string $wd, bool $conflict): void
    {
        $this->records[] = [
            'in' => $in,
            'out' => $out,
            'method' => $method,
            'taps' => [[$method, $in]],
            'wd' => $wd,
            'conflict' => $conflict,
            'breaks' => [],
            'absences' => [],
            'auto' => false,
        ];
    }
}
