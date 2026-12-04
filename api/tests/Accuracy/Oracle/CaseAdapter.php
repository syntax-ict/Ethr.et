<?php

declare(strict_types=1);

namespace Tests\Accuracy\Oracle;

use DateTimeZone;
use InvalidArgumentException;

/**
 * Runs the oracle on one golden case and answers with what the register says.
 *
 * The oracle never sees a hand value: it reads the case's `shift`, `zone`,
 * `day`, `setup`, `punches`, `now` and `auto_run_at`, and the dates to report
 * are a question passed in. It answers under a baseline reading of every
 * Undecided rule and again under each single alternative reading; a field that
 * changes between them is an Undecided value, a field that does not is
 * answered. A field the register does not cover is a NoOpinion.
 */
final class CaseAdapter
{
    private const SETUP_KEYS = ['holiday', 'holiday_elsewhere', 'leave', 'hire_date', 'termination_date', 'peer', 'peer_voided', 'attendance_start', 'auto_checkout'];

    private const DEFAULT_AUTO_CHECKOUT_MINUTES = 120;

    /**
     * @param  array<string, mixed>  $case
     * @param  array<string, array<string, mixed>>  $shifts  fixtures/shifts.php
     * @param  list<string>|null  $dates  work dates to report; null: every work date a punch touches, and the case's day
     * @param  array<string, string>  $effective  fixtures/effective-dates.php: the date each rule takes effect. Required, so a caller cannot read every date the old way by forgetting it; an empty array does that on purpose.
     * @return array{outcomes: list<mixed>, live: mixed, conflicts: mixed, days: array<string, array<string, mixed>>, meta: array{decided: list<string>, implemented: list<string>, undecided: list<string>}}
     */
    public static function run(array $case, array $shifts, ?array $dates, array $effective): array
    {
        $baseline = self::answer($case, $shifts, $dates, new Readings, $effective);
        $answer = $baseline;
        $reported = array_keys($baseline['days']);

        foreach (Readings::alternatives() as [$rule, $readings]) {
            $alternative = self::answer($case, $shifts, $reported, $readings, $effective);

            $paths = [];
            self::differences($baseline, $alternative, [], $paths);
            foreach ($paths as $path) {
                self::blank($answer, $path, $rule, self::valueAt($alternative, $path));
            }
        }

        $undecided = [];
        foreach ($answer['days'] as $date => &$day) {
            $rules = [];
            self::collect($day, $rules);
            $day['trace']['undecided'] = array_keys($rules);
            sort($day['trace']['undecided']);
            $undecided += $rules;
        }
        unset($day);
        foreach (['live', 'conflicts', 'outcomes'] as $key) {
            self::collect($answer[$key], $undecided);
        }
        $rules = array_keys($undecided);
        sort($rules);
        $answer['meta']['undecided'] = $rules;

        return $answer;
    }

    /**
     * One reading of the rules, with no Undecided values in it.
     *
     * @return array<string, mixed>
     */
    private static function answer(array $case, array $shifts, ?array $dates, Readings $readings, array $effective): array
    {
        // AR-MIN-19: the work date from which a day is read as one day; null reads every date as AR-MIN-18.
        $dayReading = isset($effective['attendance.day_reading']) ? Calendar::date((string) $effective['attendance.day_reading']) : null;
        $tz = Calendar::zone((string) ($case['zone'] ?? 'Africa/Addis_Ababa'));
        $day = Calendar::date((string) ($case['day'] ?? '2026-10-13'));
        $setup = self::setup($case['setup'] ?? []);
        $shift = isset($case['shift']) ? Shifts::normalise($shifts[$case['shift']]) : null;

        $resolver = new Resolver($shift, $tz, $readings, $setup['termination_date'] ?? null);
        $lastPunch = null;

        // The runs of the automatic check-out job: `auto_runs` are each run in
        // arrival order with the punches (after every punch earlier than it,
        // before every later one); `auto_run_at` is one run after all punches.
        if (isset($case['auto_runs']) && isset($case['auto_run_at'])) {
            throw new InvalidArgumentException('give auto_runs or auto_run_at, not both');
        }
        $pending = [];
        foreach ($case['auto_runs'] ?? [] as $text) {
            $pending[] = self::time((string) $text, $day, $tz)[0];
        }
        sort($pending);
        $afterAll = isset($case['auto_run_at']) ? self::time($case['auto_run_at'], $day, $tz)[0] : null;
        if (isset($setup['auto_checkout']) !== ($pending !== [] || $afterAll !== null)) {
            throw new InvalidArgumentException('setup.auto_checkout and auto_runs / auto_run_at must be given together');
        }
        $lastRun = $afterAll;
        $run = static function (int $at) use ($resolver, $setup, &$lastRun): void {
            $resolver->runAutoCheckout($setup['auto_checkout'], $at);
            $lastRun = max($lastRun ?? $at, $at);
        };

        foreach ($case['punches'] ?? [] as $p) {
            $method = (string) ($p['method'] ?? 'web');
            if ($p['type'] === 'manual') {
                [$in] = self::time($p['in'], $day, $tz);
                [$out, $explicit] = self::time($p['out'], $day, $tz);
                if (! $explicit && $out < $in) {
                    [$out] = self::time($p['out'], Calendar::addDays($day, 1), $tz);
                }
                while ($pending !== [] && $pending[0] < $in) {
                    $run(array_shift($pending));
                }
                $resolver->punch(['type' => 'manual', 'method' => $method, 'in' => $in, 'out' => $out]);
                $lastPunch = max($lastPunch ?? $out, $out);

                continue;
            }
            if (! in_array($p['type'], ['in', 'out', 'auto'], true)) {
                throw new InvalidArgumentException("unknown punch type: {$p['type']}");
            }

            [$ts] = self::time($p['at'], $day, $tz);
            while ($pending !== [] && $pending[0] < $ts) {
                $run(array_shift($pending));
            }
            $resolver->punch([
                'type' => $p['type'],
                'method' => $method,
                'ts' => $ts,
                ...(isset($p['key']) ? ['key' => (string) $p['key']] : []),
            ]);
            $lastPunch = max($lastPunch ?? $ts, $ts);
        }
        foreach ($pending as $at) {
            $run($at);
        }
        if ($afterAll !== null) {
            $run($afterAll);
        }
        $runAt = $lastRun;

        // The day is read at `now`, else at the job's last run, else at the last punch.
        $now = isset($case['now']) ? self::time($case['now'], $day, $tz)[0] : ($runAt ?? $lastPunch);

        $records = $resolver->records();
        $classifier = new DayClassifier(self::person($setup, $day, $shift));

        if ($dates === null) {
            $dates = [$day];
            foreach ($records as $r) {
                $dates[] = $r['wd'];
            }
        }
        $dates = array_values(array_unique(array_map(Calendar::date(...), $dates)));
        sort($dates);

        // AR-ABS-10 and AR-ABS-11, from the register alone. A day that qualifies
        // holds a record that is not voided and has a punch: a peer's dated by
        // `peer` (never `peer_voided`) or this person's own live record. The
        // span read is the first date to the last date answered.
        $qualifying = array_map(static fn (array $r): string => $r['wd'], array_values($records));
        foreach (self::peerDates($setup['peer'] ?? null, $day) as $peerDay) {
            $qualifying[] = $peerDay;
        }
        $today = $now === null ? null : Calendar::localDate($now, $tz);
        $recordedInSpan = false;
        foreach ($qualifying as $q) {
            if ($today !== null && $q >= $dates[0] && $q <= $dates[count($dates) - 1] && $q < $today) {
                $recordedInSpan = true;
            }
        }
        $start = $setup['attendance_start'] ?? ($qualifying === [] ? null : min($qualifying));

        $traces = [];
        $classes = [];
        $raters = [];
        foreach ($dates as $date) {
            $traces[$date] = new Trace;
            if (isset($resolver->traces()[$date])) {
                $traces[$date]->merge($resolver->traces()[$date]);
            }
            $classes[$date] = $classifier->classify($date, $traces[$date]);
            $raters[$date] = new Rater($traces[$date], $readings, static fn (string $d): string => $classifier->classify($d, new Trace));
        }

        // Rate every record by itself (AR-MIN-04: its own break), then read each work date: from the date of
        // AR-MIN-19 as one day (DayReader), before it as AR-MIN-18 says.
        $rated = [];
        foreach ($dates as $date) {
            foreach (self::recordsOn($records, $date) as $i => $r) {
                $rated[$i] = $raters[$date]->rate($r['in'], $r['out'], $shift, $date, $classes[$date], $tz, true, $r['absences'] ?? []);
            }
        }
        [$paying, $oldRead] = self::payingRecords($records, $dayReading);
        $clipped = self::clipped($records, $dayReading);

        $days = [];
        foreach ($dates as $date) {
            $mine = self::recordsOn($records, $date);
            $reading = null;
            // AR-MIN-19, AR-MIN-17: a work date from the date is read as a day, unless one of its records is in a
            // group with a record dated before the date: that pair is read as before on both sides.
            $readsOld = array_intersect(array_keys($mine), $oldRead) !== [];
            if ($dayReading !== null && $date >= $dayReading && ! $readsOld) {
                $effectiveRecords = [];
                foreach ($mine as $i => $r) {
                    $effectiveRecords[$i] = ['in' => $clipped[$i], 'out' => $r['out'], 'absences' => $r['absences'] ?? []];
                }
                $reading = DayReader::read($date, $classes[$date], $effectiveRecords, $shift, $tz, $raters[$date], $readings, $traces[$date]);
                $reading['crossDate'] = false;
                foreach ($mine as $i => $r) {
                    $reading['crossDate'] = $reading['crossDate'] || $clipped[$i] !== $r['in'];
                }
            }
            $days[$date] = self::day($date, $classes[$date], $mine, $rated, $paying, $tz, $reading, $traces[$date])
                + ['absent' => $classifier->absent($date, $classes[$date], $mine !== [], $recordedInSpan, $start, $now, $tz, $traces[$date])]
                + ['trace' => ['decided' => $traces[$date]->decidedRules(), 'implemented' => $traces[$date]->implementedRules(), 'undecided' => []]];
        }

        $all = new Trace;
        $implemented = new Trace;
        foreach ($traces as $t) {
            $all->merge($t);
            $implemented->merge($t);
        }

        return [
            'outcomes' => $resolver->outcomes(),
            'live' => count($records),
            'conflicts' => $resolver->conflicts(),
            'days' => $days,
            'meta' => ['decided' => $all->decidedRules(), 'implemented' => $implemented->implementedRules(), 'undecided' => []],
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $mine  records of the date, keyed by their index
     * @param  array<int, array<string, mixed>>  $rated
     * @param  list<int>  $paying
     * @param  array<string, mixed>|null  $reading  DayReader's answer for a date on or after AR-MIN-19's; null before it
     * @return array<string, mixed>
     */
    private static function day(string $date, string $class, array $mine, array $rated, array $paying, DateTimeZone $tz, ?array $reading, Trace $trace): array
    {
        $notEmployed = $class === 'not_employed';
        $records = [];
        $overtime = [];
        $workedDay = 0;

        foreach ($mine as $i => $r) {
            if ($reading === null) {
                // AR-MIN-18: only a record that pays overtime (AR-OT-07) counts in the day's worked minutes.
                $pays = in_array($i, $paying, true);
                $buckets = $pays ? $rated[$i]['overtime'] : [];
                if ($pays) {
                    $workedDay += $rated[$i]['worked'];
                }
            } else {
                $buckets = $reading['perRecordOvertime'][$i];
            }
            foreach ($buckets as $bucket => $minutes) {
                $overtime[$bucket] = ($overtime[$bucket] ?? 0) + $minutes;
            }

            $records[] = [
                'status' => $rated[$i]['status'],
                'late' => $notEmployed ? new NoOpinion('not employed on this date') : $rated[$i]['late'],
                'early' => $notEmployed ? new NoOpinion('not employed on this date') : $rated[$i]['early'],
                'worked' => $rated[$i]['worked'],
                'check_in' => Calendar::format($r['in'], $tz, 'Y-m-d H:i:s'),
                'check_out' => $r['out'] === null ? null : Calendar::format($r['out'], $tz, 'Y-m-d H:i:s'),
                'breaks' => $r['breaks'],
                'metadata' => ['auto_checkout' => $r['auto']],
                'overtime' => $notEmployed ? new NoOpinion('not employed on this date') : $buckets,
            ] + ($reading === null ? [] : ['share' => $reading['share'][$i], 'overtime_counted_on' => $reading['countedOn'][$i]]);
        }

        if ($reading === null && $mine !== []) {
            $trace->implemented('AR-MIN-18');
        }

        $day = [
            'live' => count($mine),
            'class' => $class,
            'overtime' => $notEmployed ? new NoOpinion('not employed on this date') : ($reading === null ? $overtime : $reading['overtime']),
            'worked_day' => $reading === null ? $workedDay : $reading['worked'],
            'records' => $records,
        ];
        if ($reading !== null) {
            $day += [
                'late_day' => $reading['late'],
                'early_day' => $reading['early'],
                'missed_day' => $reading['missed'],
                'settled' => $reading['settled'],
                'cross_date_overlap' => $reading['crossDate'],
            ];
        }

        // The flat per-record keys describe one record; with none or several they say nothing.
        $flat = ['status', 'late', 'early', 'worked', 'check_in', 'check_out', 'breaks', 'metadata'];
        if (count($records) === 1) {
            foreach ($flat as $key) {
                $day[$key] = $records[0][$key];
            }
        } else {
            $why = new NoOpinion($records === [] ? 'no record on this date' : 'several records on this date: per-record keys need a records list');
            foreach ($flat as $key) {
                $day[$key] = $why;
            }
        }

        return $day;
    }

    /**
     * @param  list<array<string, mixed>>  $records
     * @return array<int, array<string, mixed>> keyed by index, earliest check-in first
     */
    private static function recordsOn(array $records, string $date): array
    {
        $mine = array_filter($records, static fn (array $r): bool => $r['wd'] === $date);
        uasort($mine, static fn (array $a, array $b): int => $a['in'] <=> $b['in']);

        return $mine;
    }

    /**
     * AR-MIN-18, AR-OT-07: of records that overlap, directly or through others, only the longest span pays overtime
     * and counts in the day's worked minutes, the lowest id on a tie. Only a group with a record of a work date before
     * the date of AR-MIN-19 is read so; a group of later records is DayReader's (AR-OT-14). A later record in a group
     * with an earlier one is read as before too (AR-MIN-17).
     *
     * @param  list<array<string, mixed>>  $records
     * @return array{0: list<int>, 1: list<int>} the records that pay, and every closed record of a group read as before
     */
    private static function payingRecords(array $records, ?string $dayReading): array
    {
        $closed = array_keys(array_filter($records, static fn (array $r): bool => $r['out'] !== null));

        $measure = static fn (int $i): int => $records[$i]['out'] - $records[$i]['in'];
        $overlap = static fn (int $a, int $b): bool => $records[$a]['in'] < $records[$b]['out'] && $records[$b]['in'] < $records[$a]['out'];
        $better = static fn (int $a, int $b): bool => $measure($a) > $measure($b) || ($measure($a) === $measure($b) && $a < $b);

        $group = array_combine($closed, $closed);
        $root = static function (int $i) use (&$group): int {
            while ($group[$i] !== $i) {
                $i = $group[$i];
            }

            return $i;
        };
        foreach ($closed as $a) {
            foreach ($closed as $b) {
                if ($a < $b && $overlap($a, $b)) {
                    $group[$root($b)] = $root($a);
                }
            }
        }
        $members = [];
        foreach ($closed as $i) {
            $members[$root($i)][] = $i;
        }

        $paying = [];
        $old = [];
        foreach ($members as $ids) {
            $isOld = $dayReading === null;
            foreach ($ids as $i) {
                $isOld = $isOld || $records[$i]['wd'] < $dayReading;
            }
            if (! $isOld) {
                continue;
            }
            $best = $ids[0];
            foreach ($ids as $i) {
                if ($better($i, $best)) {
                    $best = $i;
                }
            }
            $paying[] = $best;
            array_push($old, ...$ids);
        }

        return [$paying, $old];
    }

    /**
     * AR-MIN-17: a record of a work date on or after AR-MIN-19's date that overlaps a record of an earlier work
     * date, which is also on or after it, is read from the earlier one's check-out.
     *
     * @param  list<array<string, mixed>>  $records
     * @return array<int, int> the check-in each record is read from, by index
     */
    private static function clipped(array $records, ?string $dayReading): array
    {
        $from = [];
        foreach ($records as $i => $r) {
            $from[$i] = $r['in'];
            if ($dayReading === null || $r['wd'] < $dayReading || $r['out'] === null) {
                continue;
            }
            foreach ($records as $other) {
                if ($other['wd'] < $r['wd'] && $other['wd'] >= $dayReading && $other['out'] !== null && $r['in'] < $other['out'] && $other['in'] < $r['out']) {
                    $from[$i] = max($from[$i], $other['out']);
                }
            }
        }

        return $from;
    }

    /**
     * @param  array<string, mixed>  $raw
     * @return array<string, mixed>
     */
    private static function setup(array $raw): array
    {
        foreach (array_keys($raw) as $key) {
            if (! in_array($key, self::SETUP_KEYS, true)) {
                throw new InvalidArgumentException("unknown setup key: {$key}");
            }
        }

        if (array_key_exists('auto_checkout', $raw)) {
            $raw['auto_checkout'] = match (true) {
                $raw['auto_checkout'] === true => self::DEFAULT_AUTO_CHECKOUT_MINUTES,
                is_int($raw['auto_checkout']) && $raw['auto_checkout'] >= 0 => $raw['auto_checkout'],
                default => throw new InvalidArgumentException('auto_checkout must be true or a whole number of minutes'),
            };
        }
        foreach (['holiday', 'holiday_elsewhere', 'peer', 'peer_voided'] as $key) {
            if (! isset($raw[$key]) || $raw[$key] === true || $raw[$key] === false) {
                continue;
            }
            // `peer` alone may also be a list of dates.
            foreach ($key === 'peer' ? (array) $raw[$key] : [$raw[$key]] as $value) {
                Calendar::date((string) $value);
            }
        }
        if (isset($raw['attendance_start'])) {
            Calendar::date((string) $raw['attendance_start']);
        }
        foreach (['hire_date', 'termination_date'] as $key) {
            if (isset($raw[$key])) {
                Calendar::date((string) $raw[$key]);
            }
        }
        if (isset($raw['leave'])) {
            if (! is_array($raw['leave']) || count($raw['leave']) !== 2) {
                throw new InvalidArgumentException('leave must be [from, to]');
            }
            Calendar::date((string) $raw['leave'][0]);
            Calendar::date((string) $raw['leave'][1]);
        }

        return $raw;
    }

    /**
     * The dates of a peer's record: the case's day for `true`, one date, or a list.
     *
     * @return list<string>
     */
    private static function peerDates(mixed $peer, string $day): array
    {
        if ($peer === null || $peer === false) {
            return [];
        }
        if ($peer === true) {
            return [$day];
        }

        return array_values(array_map(static fn (mixed $d): string => Calendar::date((string) $d), (array) $peer));
    }

    /**
     * @param  array<string, mixed>  $setup
     * @param  array<string, mixed>|null  $shift
     * @return array{hire: string, termination: ?string, holidays: list<string>, leave: ?array{0: string, 1: string}, shift: ?array<string, mixed>}
     */
    private static function person(array $setup, string $day, ?array $shift): array
    {
        $holiday = $setup['holiday'] ?? false;
        $holidays = [];
        if ($holiday === true) {
            $holidays[] = $day;
        } elseif (is_string($holiday)) {
            $holidays[] = $holiday;
        }
        // `holiday_elsewhere` is another branch's holiday (AR-ABS-03): not this person's.

        return [
            'hire' => $setup['hire_date'] ?? '2024-01-01',
            'termination' => $setup['termination_date'] ?? null,
            'holidays' => $holidays,
            'leave' => $setup['leave'] ?? null,
            'shift' => $shift,
        ];
    }

    /**
     * `08:46`, `08:45:30`, `+1 06:05` or `-1 22:00` on `$day` in `$tz`, cut to the whole minute (AR-CLOCK-06).
     *
     * @return array{0: int, 1: bool} the moment, and whether a day offset was written
     */
    private static function time(string $text, string $day, DateTimeZone $tz): array
    {
        if (! preg_match('/^(?:([+-]\d+) )?(\d{2}:\d{2}(?::\d{2})?)$/', $text, $m)) {
            throw new InvalidArgumentException("unreadable time: '{$text}'");
        }
        $offset = ($m[1] ?? '') === '' ? 0 : (int) $m[1];

        $moment = Calendar::at(Calendar::addDays($day, $offset), Calendar::clockSeconds($m[2]), $tz);

        // AR-CLOCK-06: the time is cut to the whole minute where it enters, so everything after reads whole minutes.
        return [$moment - $moment % 60, ($m[1] ?? '') !== ''];
    }

    // -- readings --------------------------------------------------------

    /**
     * Paths of every leaf where the alternative answer differs from the baseline.
     *
     * @param  list<string|int>  $path
     * @param  list<list<string|int>>  $paths
     */
    private static function differences(mixed $base, mixed $alternative, array $path, array &$paths): void
    {
        if (self::isBranch($base, $path)) {
            foreach ($base as $key => $value) {
                if ($key === 'trace' || $key === 'meta') {
                    continue;
                }
                $other = is_array($alternative) && array_key_exists($key, $alternative) ? $alternative[$key] : new NoOpinion('absent in the alternative reading');
                self::differences($value, $other, [...$path, $key], $paths);
            }

            return;
        }

        // A field the register has no opinion on stays without one in every reading.
        if ($base instanceof NoOpinion) {
            return;
        }

        if (self::canonical($base) !== self::canonical($alternative)) {
            $paths[] = $path;
        }
    }

    /** A leaf is a scalar, an object, or an array holding no nested arrays; outcomes are leaves one by one. */
    private static function isBranch(mixed $value, array $path): bool
    {
        if (! is_array($value)) {
            return false;
        }
        if (end($path) === 'overtime' || end($path) === 'metadata' || end($path) === 'breaks') {
            return false;
        }
        if ($path === []) {
            return true;
        }
        if ($path === ['outcomes']) {
            return true;
        }
        foreach ($value as $item) {
            if (is_array($item)) {
                return true;
            }
        }

        return count($path) === 1; // `days` itself
    }

    private static function canonical(mixed $value): string
    {
        if (is_array($value) && ! array_is_list($value)) {
            ksort($value);
        }

        return serialize($value);
    }

    /** @param list<string|int> $path */
    private static function blank(array &$answer, array $path, string $rule, mixed $other): void
    {
        $node = &$answer;
        foreach ($path as $key) {
            $node = &$node[$key];
        }
        if (! $node instanceof Undecided) {
            $node = new Undecided([$rule], $node);
        } else {
            $node = new Undecided(array_values(array_unique([...$node->rules, $rule])), $node->literal, $node->values);
        }

        $known = array_map(self::canonical(...), $node->values);
        if (! in_array(self::canonical($other), $known, true)) {
            $node = new Undecided($node->rules, $node->literal, [...$node->values, $other]);
        }
    }

    /** @param list<string|int> $path */
    private static function valueAt(array $answer, array $path): mixed
    {
        $node = $answer;
        foreach ($path as $key) {
            if (! is_array($node) || ! array_key_exists($key, $node)) {
                return new NoOpinion('absent in the alternative reading');
            }
            $node = $node[$key];
        }

        return $node;
    }

    /** @param array<string, true> $rules */
    private static function collect(mixed $value, array &$rules): void
    {
        if ($value instanceof Undecided) {
            foreach ($value->rules as $rule) {
                $rules[$rule] = true;
            }

            return;
        }
        if (is_array($value)) {
            foreach ($value as $key => $item) {
                if ($key !== 'trace') {
                    self::collect($item, $rules);
                }
            }
        }
    }
}
