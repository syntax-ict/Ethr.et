<?php

declare(strict_types=1);

namespace Tests\Accuracy\Oracle;

use Closure;
use DateTimeZone;

/**
 * Register sections 1 to 4 and 9: one resolved record in, its status, minutes
 * and overtime buckets out. It never decides which records exist. Every
 * Undecided rule it meets is read through the Readings it was given.
 */
final class Rater
{
    /**
     * @param  Closure(string): string  $classOf  the class of any calendar date (AR-OT-13)
     */
    public function __construct(
        private readonly Trace $trace,
        private readonly Readings $readings,
        private readonly Closure $classOf,
    ) {}

    /**
     * @param  array<string, mixed>|null  $shift  from Shifts::normalise()
     * @param  string  $class  workday, rest_day, holiday, on_leave or not_employed
     * @param  list<array{0: int, 1: int}>  $absences  recorded absences (a break out and its in) of the record, as moments
     * @return array{status: mixed, late: int, early: int, worked: int, overtime: array<string, int>}
     */
    public function rate(int $in, ?int $out, ?array $shift, string $workDate, string $class, DateTimeZone $tz, bool $takeBreak = true, array $absences = []): array
    {
        // AR-CLOCK-04: every count of minutes is cut down.
        $this->trace->implemented('AR-CLOCK-04');

        // AR-ABS-08 is read here: a leave day rated as a day off or as a workday.
        $dayOff = in_array($class, ['holiday', 'rest_day', 'not_employed'], true)
            || ($class === 'on_leave' && $this->readings->flag('leave_day_off'));

        return [
            ...$this->statusAndMinutes($in, $out, $shift, $workDate, $dayOff, $tz, $absences),
            'worked' => $this->worked($in, $out, $shift, $takeBreak, $workDate, $tz, $absences),
            'overtime' => $this->overtime($in, $out, $shift, $workDate, $class, $dayOff, $tz),
        ];
    }

    /** @return array{status: mixed, late: int, early: int} */
    private function statusAndMinutes(int $in, ?int $out, ?array $shift, string $workDate, bool $dayOff, DateTimeZone $tz, array $absences = []): array
    {
        if ($shift === null) {
            $this->trace->decided('AR-SHIFT-06');

            return ['status' => 'pending', 'late' => 0, 'early' => 0];
        }

        if ($dayOff) {
            $this->trace->implemented('AR-MIN-06');

            return [
                'status' => new NoOpinion('the register gives no status for a record on a day that is not a working day'),
                'late' => 0,
                'early' => 0,
            ];
        }

        [$start, $end] = Shifts::window($shift, $workDate, $tz);
        $this->trace->decided('AR-STATUS-02');

        $gap = Shifts::gap($shift, $workDate, $tz);
        if ($gap !== null) {
            return $this->splitStatusAndMinutes($in, $out, $shift, $start, $end, $gap, $absences);
        }

        $early = 0;
        if ($out !== null) {
            $missed = intdiv($end - $out, 60);
            // AR-STATUS-03; punches are whole minutes (AR-CLOCK-06), so the comparison is in minutes.
            $isEarly = $missed > $shift['early'];
            if ($isEarly) {
                $this->trace->decided('AR-STATUS-03');
                $this->trace->decided('AR-MIN-02');
                $early = $missed;
            }
        }

        // AR-STATUS-01; the check-in is a whole minute (AR-STATUS-07).
        $present = $in <= $start + $shift['grace'] * 60;
        $this->trace->decided('AR-STATUS-01');

        if ($present) {
            return ['status' => $early > 0 ? 'early_leave' : 'present', 'late' => 0, 'early' => $early];
        }

        $this->trace->decided('AR-MIN-01');
        if ($early > 0) {
            $this->trace->decided('AR-STATUS-04');
            $this->trace->decided('AR-MIN-03');
        }

        return ['status' => 'late', 'late' => intdiv($in - $start, 60), 'early' => $early];
    }

    /**
     * Section 11 for a shift with a second segment: arrival (AR-SPLIT-03), late
     * return (AR-SPLIT-04, AR-SPLIT-13) and early minutes (AR-SPLIT-05).
     *
     * @param  array<string, mixed>  $shift
     * @param  array{0: int, 1: int}  $gap  split_out and split_in as moments
     * @param  list<array{0: int, 1: int}>  $absences
     * @return array{status: mixed, late: int, early: int}
     */
    private function splitStatusAndMinutes(int $in, ?int $out, array $shift, int $start, int $end, array $gap, array $absences): array
    {
        [$splitOut, $splitIn] = $gap;
        $grace = $shift['grace'];
        $within = fn (int $moment, int $from): bool => $this->readings->flag('grace_minutes')
            ? intdiv($moment - $from, 60) <= $grace
            : $moment <= $from + $grace * 60;

        // AR-SPLIT-03: an arrival at or after split_out is rated against split_in.
        $segment = $in >= $splitOut ? $splitIn : $start;
        $this->trace->decided('AR-SPLIT-03');
        $arrivalLate = ! $within($in, $segment);
        $late = $arrivalLate ? intdiv($in - $segment, 60) : 0;

        // AR-SPLIT-04: a record checked in before split_out, and its first return at or after split_out.
        $returnLate = false;
        if ($in < $splitOut) {
            foreach ($absences as [$from, $back]) {
                // AR-SPLIT-04: only an absence that began before split_in closes a return from the gap; one that begins at or after split_in is an ordinary break.
                if ($from < $splitIn && $back >= $splitOut) {
                    $this->trace->decided('AR-SPLIT-04');
                    if (! $within($back, $splitIn)) {
                        $returnLate = true;
                        $late += intdiv($back - $splitIn, 60);
                    } elseif ($arrivalLate) {
                        // AR-SPLIT-04: a record already late counts its return from split_in with no grace taken off
                        // (the minutes of a present record stay 0, AR-MIN-01); AR-SPLIT-14 reads 30 + 8 = 38 for it alone.
                        $late += max(0, intdiv($back - $splitIn, 60));
                    }
                    break;
                }
            }
        }

        // AR-SPLIT-05: whether it is an early departure is AR-STATUS-03 against the shift's end; the minutes are the scheduled work left.
        $early = 0;
        if ($out !== null) {
            $missed = intdiv($end - $out, 60);
            $isEarly = $this->readings->flag('minutes')
                ? $missed > $shift['early']
                : $out < $end - $shift['early'] * 60;
            if ($isEarly) {
                $this->trace->decided('AR-STATUS-03');
                $this->trace->decided('AR-SPLIT-05');
                foreach ([[$start, $splitOut], [$splitIn, $end]] as [$from, $to]) {
                    $early += max(0, intdiv($to - max($from, $out), 60));
                }
            }
        }

        $this->trace->decided('AR-STATUS-01');
        if ($arrivalLate || $returnLate) {
            $this->trace->decided('AR-MIN-01');
            if ($early > 0) {
                $this->trace->decided('AR-STATUS-04');
                $this->trace->decided('AR-MIN-03');
            }

            return ['status' => 'late', 'late' => $late, 'early' => $early];
        }

        return ['status' => $early > 0 ? 'early_leave' : 'present', 'late' => 0, 'early' => $early];
    }

    /** @param list<array{0: int, 1: int}> $absences */
    private function worked(int $in, ?int $out, ?array $shift, bool $takeBreak, string $workDate = '', ?DateTimeZone $tz = null, array $absences = []): int
    {
        if ($out === null) {
            $this->trace->implemented('AR-MIN-05');

            return 0;
        }

        if ($shift === null) {
            $this->trace->implemented('AR-MIN-05');
        }
        $this->trace->decided('AR-MIN-04');

        // AR-MIN-04: the fixed break once, never below zero. Once per record or
        // once per day is AR-MIN-08, read through $takeBreak by the caller.
        $gapSeconds = 0;
        $gap = $shift !== null && $tz !== null ? Shifts::gap($shift, $workDate, $tz) : null;
        if ($gap !== null) {
            // AR-SPLIT-02: the union of the gap and every absence that overlaps it, cut to the record.
            $this->trace->decided('AR-SPLIT-02');
            $intervals = [$gap];
            foreach ($absences as [$from, $to]) {
                if ($from < $gap[1] && $to > $gap[0]) {
                    $intervals[] = [$from, $to];
                }
            }
            usort($intervals, static fn (array $a, array $b): int => $a[0] <=> $b[0]);
            $cursor = null;
            foreach ($intervals as [$from, $to]) {
                $from = max($from, $in, $cursor ?? $in);
                $to = min($to, $out);
                if ($to > $from) {
                    $gapSeconds += $to - $from;
                }
                $cursor = max($cursor ?? $to, $to);
            }
        }

        return max(0, intdiv($out - $in - $gapSeconds, 60) - ($takeBreak ? ($shift['break'] ?? 0) : 0));
    }

    /**
     * Overtime buckets in minutes, zero buckets left out.
     *
     * @return array<string, int>
     */
    private function overtime(int $in, ?int $out, ?array $shift, string $workDate, string $class, bool $dayOff, DateTimeZone $tz): array
    {
        if ($out === null || $out <= $in || $class === 'not_employed') {
            return [];
        }

        if ($dayOff) {
            $this->trace->decided('AR-OT-02');
            $from = $in; // the whole span, no break subtracted
        } else {
            if ($shift === null) {
                $this->trace->decided('AR-OT-08');

                return [];
            }
            // AR-OT-01 (and AR-MIN-07: arriving early earns nothing): from the later of the shift's end and the check-in.
            $this->trace->decided('AR-OT-01');
            $from = max(Shifts::window($shift, $workDate, $tz)[1], $in);
            if ($out <= $from) {
                return [];
            }
        }

        // Seconds per kind, each calendar day of the span taking the work date's
        // class, or its own (AR-OT-13).
        $effective = $dayOff && $class === 'on_leave' ? 'rest_day' : $class;
        $seconds = [];
        $cursor = $from;
        while ($cursor < $out) {
            $date = Calendar::localDate($cursor, $tz);
            $segmentEnd = min($out, Calendar::at(Calendar::addDays($date, 1), 0, $tz));
            $segmentClass = $effective;
            if ($this->readings->flag('calendar_day_class') && $date !== $workDate) {
                $own = ($this->classOf)($date);
                $segmentClass = in_array($own, ['holiday', 'rest_day'], true) ? $own : 'workday';
            }
            $night = $this->nightSeconds($cursor, $segmentEnd, $tz);
            $day = ($segmentEnd - $cursor) - $night;

            foreach ($this->kinds($segmentClass, $day, $night) as $kind => $s) {
                $seconds[$kind] = ($seconds[$kind] ?? 0) + $s;
            }
            $cursor = $segmentEnd;
        }

        return $this->cut($seconds);
    }

    /**
     * @return array<string, int> seconds by overtime kind for one segment
     */
    private function kinds(string $class, int $daySeconds, int $nightSeconds): array
    {
        switch ($class) {
            case 'holiday':
                $this->trace->decided('AR-OT-11');
                $this->trace->decided('AR-OT-03');

                return ['holiday' => $daySeconds, 'holiday_night' => $nightSeconds];
            case 'rest_day':
                // AR-OT-12 (Implemented): no rest day night rate.
                $this->trace->implemented('AR-OT-12');

                return ['rest_day' => $daySeconds + $nightSeconds];
            default:
                $this->trace->decided('AR-OT-03');

                return ['normal' => $daySeconds, 'night' => $nightSeconds];
        }
    }

    /**
     * Whole minutes per kind. Both ends of the span are whole minutes (every
     * punch is cut where it enters, AR-CLOCK-06) and so are the shift's end and
     * the night window's edges, so no kind has seconds left over (AR-CLOCK-07).
     *
     * @param  array<string, int>  $seconds
     * @return array<string, int>
     */
    private function cut(array $seconds): array
    {
        $this->trace->implemented('AR-CLOCK-04');
        $minutes = array_map(static fn (int $s): int => intdiv($s, 60), $seconds);

        return array_filter($minutes, static fn (int $m): bool => $m > 0);
    }

    /**
     * Seconds of [from, to) inside the night window, 22:00 up to but not
     * including 06:00, on every calendar day the span touches (AR-OT-03).
     */
    private function nightSeconds(int $from, int $to, DateTimeZone $tz): int
    {
        $seconds = 0;
        $date = Calendar::addDays(Calendar::localDate($from, $tz), -1);
        $last = Calendar::addDays(Calendar::localDate($to, $tz), 1);

        while ($date <= $last) {
            $next = Calendar::addDays($date, 1);
            $midnight = Calendar::at($date, 0, $tz);
            foreach ([[$midnight, Calendar::at($date, 6 * 3600, $tz)], [Calendar::at($date, 22 * 3600, $tz), Calendar::at($next, 0, $tz)]] as [$windowStart, $windowEnd]) {
                $seconds += max(0, min($to, $windowEnd) - max($from, $windowStart));
            }
            $date = $next;
        }

        return $seconds;
    }
}
