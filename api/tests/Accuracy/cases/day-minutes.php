<?php

declare(strict_types=1);

/*
 * A day's minutes and overlapping overtime: AR-MIN-08, AR-MIN-09, AR-OT-14 and
 * the rows that came with them (AR-MIN-19 to AR-MIN-18, AR-SPLIT-14). Ruled by the
 * owner on 2026-12-01, amended 2026-12-02; no accountant has signed. DATA ONLY.
 *
 * Every figure is typed by hand from docs/ATTENDANCE-RULES.md by an author who had
 * not seen the engine, before the oracle or the engine was asked.
 *
 * Two readings of one input. The day reading applies to work dates on or after the
 * date in `attendance.day_reading`, 2027-01-01 (AR-MIN-19). Each case id therefore
 * appears twice, with the same punches on two days:
 *
 *   GC-...-pre   Tuesday 2026-10-13 (rest day cases Saturday 2026-10-17): the earlier reading
 *                (AR-MIN-18), asserted per record only. The day keys below are absent.
 *   GC-...-post  Wednesday 2027-01-13 (rest day cases Saturday 2027-01-16): the day reading.
 *
 * The keys of the day reading, new here:
 *   worked_day   the day's worked minutes (AR-MIN-08, AR-MIN-09)
 *   late_day     the day's late minutes, from the earliest check-in (AR-MIN-13)
 *   early_day    the day's early minutes, from the latest check-out (AR-MIN-13, AR-MIN-14)
 *   missed_day   late + early + the uncovered minutes inside the window less the break (AR-MIN-13)
 *   share        a record's minutes of the day (AR-MIN-16), in a `records` entry
 *   overtime_counted_on   in a `records` entry: null when the record pays or is alone in its
 *                group, else the 1-based place, by check-in, of the carrier that pays for it
 *                (AR-OT-14). The place is how a case names a record.
 *   cross_date_overlap    true on the later-dated day whose record was read from an earlier one's
 *                check-out and flagged for HR (AR-MIN-17)
 * Per-record `worked`, `late` and `early` (AR-MIN-04, AR-MIN-01, AR-MIN-02) are the record's own
 * and are asserted before the date only.
 *
 * Case by case, the arithmetic. S1 is 08:30 to 17:30, grace 15, early departure 15, break 60.
 * SP1 is 08:00 to 12:00 and 14:00 to 18:00, grace 10, early departure 15, break 0.
 *
 * GC-DAYMIN-001, in 08:25, out 10:00, in 13:01, out 17:30. The return is 181 minutes after the
 * check-out, so a second record and a conflict (AR-BREAK-02).
 *   pre   record 1: 95 - 60 = 35, early 17:30 - 10:00 = 450, late 0; record 2: 269 - 60 = 209,
 *         late 13:01 - 08:30 = 271, early 0. The plan said 35, 209, 271, 450: equal.
 *   post  covered 95 + 269 = 364; gap 181, which holds the 60 break, so nothing is taken: 364.
 *         late 0 (08:25), early 0 (17:30), missed 0 + 0 + (181 - 60) = 121. Shares 95 and 269.
 * GC-DAYMIN-002, in 08:20, out 17:21, then an entry 07:21 to 08:23 (the GC-DAY-016 shape).
 *   pre   by check-in the entry is first: 62 - 60 = 2, early 17:30 - 08:23 = 547, late 0;
 *         the live record 541 - 60 = 481, late 0, early 0 (17:21 is not before 17:15).
 *         The day, record by record, is 483; the ledger says 481. The plan said "agent: 481
 *         (unverified)", which is the ledger's day figure and not a record's.
 *   post  covered 07:21 to 17:21 = 600, no gap, break once: 540. Late 0 (07:21), early 0 (17:21).
 *         Missed 0. Shares: entry 62 - 60 = 2, live record 08:23 to 17:21 = 538. No overtime.
 * GC-DAYMIN-003, in 08:30, out 12:00, in 15:31 and no check-out. 211 minutes is more than 180: a
 *   second record, open.
 *   pre   record 1: 210 - 60 = 150, early 330; record 2: late 15:31 - 08:30 = 421, worked 0.
 *   post  late 0 (earliest check-in 08:30). Early 0 because a record is open (AR-MIN-14). Ruled
 *         2026-12-02 (R4a): the open check-in closes the 211 minute gap, which holds the break, so
 *         worked 210, missed 0 + 0 + (211 - 60) = 151, shares 210 and 0.
 * GC-DAYMIN-004, in 08:30, out 10:00, in 14:00, out 17:30. A gap of 240: a second record.
 *   pre   record 1: 90 - 60 = 30, early 450; record 2: 210 - 60 = 150, late 330.
 *   post  covered 90 + 210 = 300, gap 240 holds the break: 300. Late 0, early 0, missed 240 - 60 = 180.
 *         Shares 90 and 210.
 * GC-DAYMIN-005, entries 07:00 to 07:30 and 08:30 to 17:30. (Live punches would be one record: a
 *   60 minute return rejoins the day.) The second check-in is far from the first: two records.
 *   pre   record 1: 30 - 60, never below zero, 0, early 17:30 - 07:30 = 600; record 2: 540 - 60 = 480.
 *   post  covered 30 + 540 = 570; gap 60 equals the break, nothing left to take: 570. Late 0, early 0.
 *         The gap is before 08:30, outside the window: missed 0. Shares 30 and 540.
 * GC-DAYMIN-006, SP1, live 08:00 to 18:00, then an entry 18:30 to 20:00.
 *   pre   record 1: 600 - 120 (the gap, AR-SPLIT-02) = 480, early 0; record 2: 90, no break on SP1;
 *         overtime from 18:30 to 20:00 = 90 normal.
 *   post  covered 600 + 90 = 690, the scheduled gap 12:00 to 14:00 is covered so 120 is taken: 570.
 *         Late 0, early 0, overtime 90 normal (the records do not overlap). Shares 480 and 90.
 *         The plan said 570 both ways: equal. Missed (AR-SPLIT-14): 18:00 to 18:30 is outside the two
 *         halves of the shift, U 0, so 0. Pre, the entry 18:30 is at or after split_out, so it is rated
 *         against split_in 14:00 + grace 10 (AR-SPLIT-03): late 18:30 - 14:00 = 270.
 * GC-DAYMIN-007, SP1, entries 08:00 to 12:00 and 14:30 to 18:00. (Live punches would be one record,
 *   AR-SPLIT-07.)
 *   pre   record 1: 240, early 240 (AR-SPLIT-05); record 2: in 14:30 against 14:00 + grace 10:
 *         late 30, worked 210.
 *   post  covered 240 + 210 = 450; the scheduled gap is not covered, so none is taken: 450. Late: the
 *         arrival 08:00 is on time, the first coverage after 12:00 is 14:30, 30 after 14:00 and past
 *         grace: 30. Early from the latest check-out 18:00: 0. Shares 240 and 210. Missed: late 30 +
 *         early 0 + max(0, U - 0), U 0 because 14:00 to 14:30 is the late return and 12:00 to 14:00 the
 *         scheduled gap: 30.
 * Third leg, from the independent review (rulings R3b, R3c, R4b, R3d, R6b):
 * GC-DAYMIN-008, SP1, entries 08:00 to 12:00 and 14:08 to 18:00 (R3b).
 *   pre   rec1 240, early 240; rec2 in 14:08 is within 14:00 + 10: late 0, worked 232.
 *   post  covered 240 + 232 = 472, the scheduled gap is not covered: 472. The first coverage after 12:00
 *         is 14:08, not later than 14:10: late 0. Early 0. U: 14:00 to 14:08 is the stretch after
 *         split_in, not uncovered time: missed 0. Shares 240 and 232.
 * GC-DAYMIN-009, SP1, live in 08:00, out 12:00, in 14:30 (rejoined: 150 <= 180 + 120), out 18:00, then an
 *   entry 18:30 to 20:00 (R3c).
 *   pre   rec1: 600 - union(gap 12:00 to 14:00, absence 12:00 to 14:30) 150 = 450, late 30 (AR-SPLIT-04); rec2 late 270, 90.
 *   post  the absence is not coverage: 450 + 90 = 540 covered, nothing of the gap is left to take: 540.
 *         Late 0 + the return 14:30 - 14:00 = 30. Early 0. U 0 (12:00 to 14:30 is the gap and the late
 *         return, 18:00 to 18:30 is outside the halves): missed 30. The plan said 540, 30, 30: equal.
 * GC-DAYMIN-014, S1, live in 08:25, out 12:00, in 15:00 (a 180 minute lunch, rejoined: AR-BREAK-01), out 17:30.
 *   One record 08:25 to 17:30 with an absence 12:00 to 15:00. Pre: 545 - 60 = 485 (AR-MIN-04), late 0, early 0.
 *   Post: an absence on an ordinary shift stays coverage, so the day is the record: covered 545, no gap between
 *   sessions, break once: 485; missed 0; share 485.
 * GC-DAYMIN-010 (R8b, shares 89 and 271 of a day of 360) is NOT written: it needs records stored with
 *   seconds (08:30:40, 17:30:50), and this format cuts every punch to the minute where it enters
 *   (AR-CLOCK-06), for the engine and the oracle alike, so the same punches give 90 and 270. It needs a
 *   feature test that stores the seconds.
 * GC-DAYMIN-011, SP6 (SP1 with a 30 minute break), entries 08:00 to 12:00 and 14:00 to 18:00 (R3d).
 *   pre   rec1 240 - 30 = 210 (early 240), rec2 240 - 30 = 210, late 0.
 *   post  covered 480, the gap is the scheduled one so nothing counts toward the break: 480 - 30 = 450.
 *         Late 0, early 0, missed 0 + 0 + max(0, 0 - 30) = 0. Shares 240 - 30 = 210 and 240.
 * Fourth leg, from the second independent review (rulings R3b for one record, R3e; 2026-12-04):
 * GC-DAYMIN-015, SP6 (SP1 with a 30 minute break), entries 08:00 to 12:00 and 14:30 to 18:00 (R3e).
 *   pre   rec1 240 - 30 = 210 (early 240); rec2 in 14:30 against 14:00 + 10: late 30, worked 210 - 30 = 180.
 *   post  covered 240 + 210 = 450. The stretch 14:00 to 14:30 is the late return: it is never credited to the
 *         break, so the break is taken in full: 450 - 30 = 420 (not 450). Late 30, early 0, missed 30 + 0 + 0 = 30.
 *         Shares, the break taken from the earliest record first: 240 - 30 = 210 and 210.
 * GC-DAYMIN-016, SP6, one live record in 08:00, out 12:00, in 14:30, out 18:00 (rejoined, as GC-DAYMIN-009).
 *   pre   600 minus the absence 12:00 to 14:30 (150, it touches the gap) = 450, minus the break 30 = 420;
 *         late 30 (AR-SPLIT-04), early 0.
 *   post  a day of one record reads as two records do (R3b, R3e): worked 420, late 30, early 0, missed 30,
 *         share 420.
 * GC-DAYMIN-017, SP6, entries 08:00 to 12:00 and 14:08 to 18:00 (R3e, within grace).
 *   pre   rec1 240 - 30 = 210 (early 240); rec2 in 14:08 within 14:00 + 10: late 0, worked 232 - 30 = 202.
 *   post  covered 240 + 232 = 472; the stretch 14:00 to 14:08 is the return, not credited to the break:
 *         472 - 30 = 442. Late 0, early 0, missed 0. Shares 240 - 30 = 210 and 232.
 * GC-DAYMIN-018, SP1, one live record in 08:30, out 12:00, in 14:08, out 18:00 (R3b for one record).
 *   pre   the record runs 08:30 to 18:00 = 570 less the absence 12:00 to 14:08 (128) = 442. Late: 30 for the
 *         arrival (past grace) plus 8 for the return, which has no grace once the arrival is late
 *         (AR-SPLIT-04 as implemented) = 38. Early 0.
 *   post  the return 14:08 is within 14:00 + 10, so it is not late. Late 30 (the arrival), early 0, missed 30,
 *         worked 442, share 442.
 * Fifth leg, from the stress test of 2026-12-04 (rulings R3f, R3g, R2d, R3h). SP1 is 08:00 to 12:00 and 14:00 to 18:00, grace 10,
 * break 0; SP6 is SP1 with a break of 30.
 * GC-DAYMIN-019, SP6, one live record in 08:00, out 12:30, in 14:30, out 18:00 (a session into the gap).
 *   pre   600 minus the absence 12:30 to 14:30 joined to the gap (12:00 to 14:30, 150) = 450, minus the break 30 = 420;
 *         the return 14:30 is 30 after 14:00 and past grace: late 30; early 0.
 *   post  the return is the first coverage after the hole that began before 14:00: 14:30, late 30 (the defect read 0:
 *         the first coverage after 12:00 was taken as 12:30). Covered 270 + 210 = 480, less the gap 12:00 to 12:30 (30)
 *         = 450, less the break 30 (no hole counts toward it) = 420. Missed 30 + 0 + 0 = 30. Share 420.
 * GC-DAYMIN-020, SP6, the same punches as two entries 08:00 to 12:30 and 14:30 to 18:00.
 *   pre   rec1 270 minus the gap overlap 30 = 240, minus the break 30 = 210, early 14:00 to 18:00 = 240, late 0;
 *         rec2 210 - 30 = 180, late 30.
 *   post  as one record: worked 420, late 30, early 0, missed 30. Shares: rec1 270 - 30 - 30 = 210, rec2 210.
 * GC-DAYMIN-021, SP6, one live record in 08:00, out 11:30, in 14:00, out 18:00.
 *   pre   600 minus the absence 11:30 to 14:00 joined to the gap (150) = 450, minus the break 30 = 420; return 14:00, late 0.
 *   post  covered 210 + 240 = 450. 11:30 to 12:00 is the part of the absence before the gap: not worked, not credited to the
 *         break, not missed. Break 30: worked 420. Late 0, early 0, missed 0. Share 420.
 * GC-DAYMIN-022, SP1, the same punches: pre 600 - 150 = 450, late 0; post worked 450, late 0, early 0, missed 0, share 450.
 * GC-DAYMIN-023, SP1, one record in 14:20, out 18:00 (an arrival in the second segment).
 *   pre   14:20 against 14:00: late 20 (AR-SPLIT-03), worked 220, early 0.
 *   post  the earliest check-in is not before 12:00, so no return is read: worked 220, late 20, early 0, missed 20, share 220.
 * GC-DAYMIN-024, SP1, one live record away 11:30 to 13:00 and 13:30 to 14:20: in 08:00, out 11:30, in 13:00, out 13:30,
 *   in 14:20, out 18:00.
 *   pre   600 minus the absences joined to the gap (11:30 to 14:20, 170) = 430; the first return is 13:00, before 14:00: late 0; early 0.
 *   post  worked 430, late 0, early 0, missed 0, share 430 (the holes 11:30 to 13:00 and 13:30 to 14:20 touch the parts of the absence).
 * GC-DAYMIN-025, SP1, the same away times as three entries 08:00 to 11:30, 13:00 to 13:30, 14:20 to 18:00.
 *   pre   rec1 210, early 11:30 to 12:00 (30) + 240 = 270, late 0; rec2 30 - 30 (the gap) = 0, late 0 (13:00 is before 14:00),
 *         early 240; rec3 14:20 against 14:00: late 20, worked 220.
 *   post  as the one record: covered 210 + 30 + 220 = 460, less the gap overlap 30 = 430. The return is the start of the second
 *         entry, 13:00, before 14:00: late 0 (not 20). Missed 0. Shares by running totals: 210, 0, 220.
 * Sixth leg, from the third review (R3i, R4c; 2026-12-04). The format has no key for "settled": the day is not settled in both.
 * GC-DAYMIN-026, SP1, live in 08:00, out 12:00, in 14:30 (rejoins into one record that is open).
 *   pre   the record's own figures: late 30 (the return 14:30 is 30 after 14:00 and past grace, AR-SPLIT-04), early 0,
 *         worked 0 (an open record covers nothing, AR-MIN-05).
 *   post  an open record covers nothing: worked 0. Its absence 12:00 to 14:30 touches the gap, so it is not presence and the return is
 *         14:30: late 30, early 0 (open), missed 30 + 0 = 30. Share 0. When it closes at 18:00: worked 450, late 30, missed 30.
 * GC-DAYMIN-027, SP6, live in 08:00 left open, then an entry 14:30 to 18:00 (the shape of GC-DAYMIN-012).
 *   pre   rec1 open: late 0, early 0, worked 0; rec2 in 14:30, in the second segment, 30 past 14:00 and past grace: late 30
 *         (AR-SPLIT-03), worked 210 - 30 = 180, early 0.
 *   post  the stretch from the open check-in to 14:30 is not a return: the person is read as present over it, so late 0, early 0
 *         (open), missed 0; it is not credited to the break either: covered 210 - 30 = 180. Shares 0 and 180.
 * GC-DAYMIN-012, S1, in 08:30 left open, then an entry 13:00 to 17:30 (R4b).
 *   pre   rec1 open: late 0, early 0, worked 0; rec2: late 270, worked 270 - 60 = 210.
 *   post  covered 270; the stretch 08:30 to 13:00 (270) is a gap for the break: nothing taken, worked 270.
 *         Late 0, early 0 (open), missed 0 (the stretch is not missed). Shares 0 and 270.
 * GC-DAYMIN-013, the GC-DAYMIN-001 punches on Thursday 2026-12-31 (before the date) and Friday 2027-01-01
 *   (the date itself). Neither is a holiday: the fixtures have none unless a case sets one, and 1 January
 *   is not an Ethiopian public holiday. Same figures as GC-DAYMIN-001 on each side.
 * GC-OT-023, S5, a record 31 December 22:00 to 1 January 06:30 and an entry dated 1 January 06:00 to 18:00
 *   (R6b). The pair overlaps 06:00 to 06:30 and the earlier record is dated before the date: both read
 *   as before (AR-MIN-18). The entry (720) is longer than the record (510) and pays; it has no overtime
 *   (its 18:00 end is before the shift's end at 06:00 on 2 January). The record does not pay: 0.
 *   Own figures: record 510 - 60 = 450, early 0, late 0; entry 720 - 60 = 660, early 06:00 next day - 18:00 = 720.
 *
 * GC-OT-017, S1, in 08:30, out 17:30, then an entry 17:00 to 20:00.
 *   pre   they overlap 17:00 to 17:30; the longer (540) pays, and it has no overtime: 0. Own worked
 *         480 and 180 - 60 = 120.
 *   post  group 08:30 to 20:00, carrier the live record: 17:30 to 20:00 = 150 normal on it, 0 on the
 *         entry. Covered 690 - 60 = 630. Shares 480 and 150. Late 0, early 0, missed 0.
 * GC-OT-018, S1, in 08:30, out 12:00, entries 11:30 to 18:00 and 17:45 to 20:00 (a chain: the first
 *   and third do not overlap).
 *   pre   one group; the longest (record 2, 390) pays: 17:30 to 18:00 = 30 normal. Own worked 150,
 *         330, 75; record 2 late 11:30 - 08:30 = 180; record 1 early 330.
 *   post  group 08:30 to 20:00, carrier record 2: 150 normal. Covered 690 - 60 = 630; late 0, early 0.
 *         Shares 150, 360, 120 (210 - 60; 12:00 to 18:00; 18:00 to 20:00). The plan said "late 180
 *         (unverified)" before, the carrier's own late: equal.
 * GC-OT-019, S1, a Saturday, entries 09:00 to 13:00 and 12:00 to 15:00.
 *   pre   the longer (240) pays the whole span: 240 rest day. Own worked 240 - 60 = 180 and 180 - 60 = 120.
 *   post  group 09:00 to 15:00: 360 rest day on record 1. Covered 360, less the break once (AR-MIN-04
 *         takes it on a rest day too): 300. The plan left 360 or 300 to this author: 300, because
 *         AR-MIN-04 and AR-MIN-05 give the break to a record with a shift. Shares 180 and 120.
 * GC-OT-020, no shift, a Saturday, the same entries. AR-ABS-02: Saturday is a rest day with no shift.
 *   pre   240 rest day, own worked 240 and 180 (no shift, no break).
 *   post  360 rest day, group of no-shift records (AR-OT-14), covered 360. Shares 240 and 120.
 * GC-OT-021, S1, in 08:30, out 17:30, then an entry 17:30 to 19:00 (touching: not one group).
 *   pre   record 1: 480; record 2: 90 - 60 = 30; overtime 90 normal. Day 510, as the plan said.
 *   post  covered 630 - 60 = 570; overtime 90 normal. Shares 480 and 90.
 * GC-OT-022, S5 (night, Monday to Friday), Friday 22:00 to Saturday 06:30 live, then a Saturday entry
 *   06:00 to 10:00. The plan wrote S2 and a Tuesday; S2 works every day of the week so no day after
 *   it is a rest day. S5 is the same shift without Saturday and Sunday.
 *   pre   the longer record (510) pays: the Saturday entry loses its 240 minutes: no overtime.
 *   post  the entry is read from 06:30 (AR-MIN-17): 06:30 to 10:00 = 210 rest day, flagged. Its
 *         worked minutes 210 - 60 = 150; Friday's 510 - 60 = 450. The Friday overtime is not asserted:
 *         its half hour after 06:00 falls on Saturday, which is AR-OT-13, undecided.
 */

$d = '2026-10-13';
$e = '2027-01-13';
$sat = '2026-10-17';
$dec31 = '2026-12-31';
$jan1 = '2027-01-01';
$satE = '2027-01-16';

$in = fn (string $at, string $method = 'web'): array => ['type' => 'in', 'at' => $at, 'method' => $method];
$out = fn (string $at, string $method = 'web'): array => ['type' => 'out', 'at' => $at, 'method' => $method];
$manual = fn (string $in, string $out, string $method = 'manual', ?string $date = null): array => ['type' => 'manual', 'in' => $in, 'out' => $out, 'method' => $method, ...($date === null ? [] : ['date' => $date])];

/** One input, two readings: the id with -pre and with -post. */
$pair = function (string $id, array $rules, ?string $shift, array $punches, array $before, array $after, ?array $dayKeys = null, array $extra = []) use ($d, $e): array {
    $dayKeys ??= [$d, $e];
    $base = ['rule' => $rules, 'source' => 'register', 'shift' => $shift, 'punches' => $punches];

    return [
        ['id' => "{$id}-pre", 'day' => $dayKeys[0], ...$base, ...$extra, 'expect' => $before],
        ['id' => "{$id}-post", 'day' => $dayKeys[count($dayKeys) - 1], ...$base, ...$extra, 'expect' => $after],
    ];
};

return [
    ...$pair('GC-DAYMIN-001', ['AR-MIN-08', 'AR-MIN-13', 'AR-MIN-16', 'AR-MIN-19', 'AR-MIN-18', 'AR-BREAK-02', 'AR-MIN-04'], 'S1',
        [$in('08:25'), $out('10:00'), $in('13:01'), $out('17:30')],
        ['live' => 2, 'conflicts' => 1, 'days' => [$d => ['live' => 2, 'records' => [['late' => 0, 'early' => 450, 'worked' => 35], ['late' => 271, 'early' => 0, 'worked' => 209]]]]],
        ['live' => 2, 'conflicts' => 1, 'days' => [$e => ['live' => 2, 'worked_day' => 364, 'late_day' => 0, 'early_day' => 0, 'missed_day' => 121, 'overtime' => [], 'records' => [['share' => 95], ['share' => 269]]]]]),

    ...$pair('GC-DAYMIN-002', ['AR-MIN-09', 'AR-MIN-08', 'AR-MIN-16', 'AR-DAY-07', 'AR-DAY-08', 'AR-MIN-19', 'AR-MIN-18', 'AR-MIN-04'], 'S1',
        [$in('08:20'), $out('17:21'), $manual('07:21', '08:23')],
        ['live' => 2, 'conflicts' => 1, 'days' => [$d => ['live' => 2, 'records' => [['late' => 0, 'early' => 547, 'worked' => 2], ['late' => 0, 'early' => 0, 'worked' => 481]]]]],
        ['live' => 2, 'conflicts' => 1, 'days' => [$e => ['live' => 2, 'worked_day' => 540, 'late_day' => 0, 'early_day' => 0, 'missed_day' => 0, 'overtime' => [], 'records' => [['share' => 2], ['share' => 538]]]]]),

    ...$pair('GC-DAYMIN-003', ['AR-MIN-14', 'AR-MIN-13', 'AR-MIN-19', 'AR-MIN-18', 'AR-BREAK-02', 'AR-MIN-05'], 'S1',
        [$in('08:30'), $out('12:00'), $in('15:31')],
        ['live' => 2, 'conflicts' => 1, 'days' => [$d => ['live' => 2, 'records' => [['late' => 0, 'early' => 330, 'worked' => 150], ['late' => 421, 'early' => 0, 'worked' => 0]]]]],
        ['live' => 2, 'conflicts' => 1, 'days' => [$e => ['live' => 2, 'worked_day' => 210, 'late_day' => 0, 'early_day' => 0, 'missed_day' => 151, 'records' => [['share' => 210], ['share' => 0]]]]]),

    ...$pair('GC-DAYMIN-004', ['AR-MIN-08', 'AR-MIN-13', 'AR-MIN-16', 'AR-MIN-19', 'AR-MIN-18', 'AR-BREAK-02', 'AR-MIN-04'], 'S1',
        [$in('08:30'), $out('10:00'), $in('14:00'), $out('17:30')],
        ['live' => 2, 'conflicts' => 1, 'days' => [$d => ['live' => 2, 'records' => [['late' => 0, 'early' => 450, 'worked' => 30], ['late' => 330, 'early' => 0, 'worked' => 150]]]]],
        ['live' => 2, 'conflicts' => 1, 'days' => [$e => ['live' => 2, 'worked_day' => 300, 'late_day' => 0, 'early_day' => 0, 'missed_day' => 180, 'overtime' => [], 'records' => [['share' => 90], ['share' => 210]]]]]),

    ...$pair('GC-DAYMIN-005', ['AR-MIN-08', 'AR-MIN-13', 'AR-MIN-16', 'AR-MIN-19', 'AR-MIN-18', 'AR-DAY-07', 'AR-MIN-04'], 'S1',
        [$manual('07:00', '07:30'), $manual('08:30', '17:30')],
        ['live' => 2, 'conflicts' => 1, 'days' => [$d => ['live' => 2, 'records' => [['late' => 0, 'early' => 600, 'worked' => 0], ['late' => 0, 'early' => 0, 'worked' => 480]]]]],
        ['live' => 2, 'conflicts' => 1, 'days' => [$e => ['live' => 2, 'worked_day' => 570, 'late_day' => 0, 'early_day' => 0, 'missed_day' => 0, 'overtime' => [], 'records' => [['share' => 30], ['share' => 540]]]]]),

    ...$pair('GC-DAYMIN-006', ['AR-SPLIT-14', 'AR-SPLIT-02', 'AR-MIN-08', 'AR-MIN-16', 'AR-MIN-19', 'AR-MIN-18', 'AR-DAY-07'], 'SP1',
        [$in('08:00'), $out('18:00'), $manual('18:30', '20:00')],
        ['live' => 2, 'conflicts' => 1, 'days' => [$d => ['live' => 2, 'overtime' => ['normal' => 90], 'records' => [['late' => 0, 'early' => 0, 'worked' => 480], ['late' => 270, 'early' => 0, 'worked' => 90]]]]],
        ['live' => 2, 'conflicts' => 1, 'days' => [$e => ['live' => 2, 'worked_day' => 570, 'late_day' => 0, 'early_day' => 0, 'missed_day' => 0, 'overtime' => ['normal' => 90], 'records' => [['share' => 480], ['share' => 90]]]]]),

    ...$pair('GC-DAYMIN-007', ['AR-SPLIT-14', 'AR-SPLIT-03', 'AR-SPLIT-05', 'AR-MIN-08', 'AR-MIN-16', 'AR-MIN-19', 'AR-MIN-18', 'AR-DAY-07'], 'SP1',
        [$manual('08:00', '12:00'), $manual('14:30', '18:00')],
        ['live' => 2, 'conflicts' => 1, 'days' => [$d => ['live' => 2, 'records' => [['late' => 0, 'early' => 240, 'worked' => 240], ['late' => 30, 'early' => 0, 'worked' => 210]]]]],
        ['live' => 2, 'conflicts' => 1, 'days' => [$e => ['live' => 2, 'worked_day' => 450, 'late_day' => 30, 'early_day' => 0, 'missed_day' => 30, 'overtime' => [], 'records' => [['share' => 240], ['share' => 210]]]]]),

    ...$pair('GC-OT-017', ['AR-OT-14', 'AR-OT-07', 'AR-OT-01', 'AR-MIN-09', 'AR-MIN-16', 'AR-MIN-19', 'AR-MIN-18', 'AR-DAY-07'], 'S1',
        [$in('08:30'), $out('17:30'), $manual('17:00', '20:00')],
        ['live' => 2, 'conflicts' => 1, 'days' => [$d => ['live' => 2, 'overtime' => [], 'records' => [['early' => 0, 'worked' => 480], ['worked' => 120]]]]],
        ['live' => 2, 'conflicts' => 1, 'days' => [$e => ['live' => 2, 'overtime' => ['normal' => 150], 'worked_day' => 630, 'late_day' => 0, 'early_day' => 0, 'missed_day' => 0, 'records' => [['share' => 480, 'overtime' => ['normal' => 150], 'overtime_counted_on' => null], ['share' => 150, 'overtime' => [], 'overtime_counted_on' => 1]]]]]),

    ...$pair('GC-OT-018', ['AR-OT-14', 'AR-OT-07', 'AR-OT-01', 'AR-MIN-09', 'AR-MIN-16', 'AR-MIN-19', 'AR-MIN-18', 'AR-DAY-07'], 'S1',
        [$in('08:30'), $out('12:00'), $manual('11:30', '18:00'), $manual('17:45', '20:00')],
        ['live' => 3, 'conflicts' => 2, 'days' => [$d => ['live' => 3, 'overtime' => ['normal' => 30], 'records' => [['early' => 330, 'worked' => 150], ['late' => 180, 'early' => 0, 'worked' => 330], ['early' => 0, 'worked' => 75]]]]],
        ['live' => 3, 'conflicts' => 2, 'days' => [$e => ['live' => 3, 'overtime' => ['normal' => 150], 'worked_day' => 630, 'late_day' => 0, 'early_day' => 0, 'missed_day' => 0, 'records' => [['share' => 150, 'overtime' => [], 'overtime_counted_on' => 2], ['share' => 360, 'overtime' => ['normal' => 150], 'overtime_counted_on' => null], ['share' => 120, 'overtime' => [], 'overtime_counted_on' => 2]]]]]),

    ...$pair('GC-OT-019', ['AR-OT-14', 'AR-OT-07', 'AR-OT-02', 'AR-MIN-09', 'AR-MIN-16', 'AR-MIN-06', 'AR-MIN-19', 'AR-MIN-18', 'AR-DAY-07'], 'S1',
        [$manual('09:00', '13:00'), $manual('12:00', '15:00')],
        ['live' => 2, 'conflicts' => 1, 'days' => [$sat => ['live' => 2, 'class' => 'rest_day', 'overtime' => ['rest_day' => 240], 'records' => [['late' => 0, 'early' => 0, 'worked' => 180], ['late' => 0, 'early' => 0, 'worked' => 120]]]]],
        ['live' => 2, 'conflicts' => 1, 'days' => [$satE => ['live' => 2, 'class' => 'rest_day', 'overtime' => ['rest_day' => 360], 'worked_day' => 300, 'late_day' => 0, 'early_day' => 0, 'records' => [['share' => 180, 'overtime' => ['rest_day' => 360], 'overtime_counted_on' => null], ['share' => 120, 'overtime' => [], 'overtime_counted_on' => 1]]]]],
        [$sat, $satE]),

    ...$pair('GC-OT-020', ['AR-OT-14', 'AR-OT-07', 'AR-OT-02', 'AR-MIN-09', 'AR-MIN-16', 'AR-ABS-02', 'AR-MIN-05', 'AR-MIN-19', 'AR-MIN-18', 'AR-DAY-07'], null,
        [$manual('09:00', '13:00'), $manual('12:00', '15:00')],
        ['live' => 2, 'conflicts' => 1, 'days' => [$sat => ['live' => 2, 'class' => 'rest_day', 'overtime' => ['rest_day' => 240], 'records' => [['late' => 0, 'early' => 0, 'worked' => 240], ['late' => 0, 'early' => 0, 'worked' => 180]]]]],
        ['live' => 2, 'conflicts' => 1, 'days' => [$satE => ['live' => 2, 'class' => 'rest_day', 'overtime' => ['rest_day' => 360], 'worked_day' => 360, 'late_day' => 0, 'early_day' => 0, 'records' => [['share' => 240, 'overtime' => ['rest_day' => 360], 'overtime_counted_on' => null], ['share' => 120, 'overtime' => [], 'overtime_counted_on' => 1]]]]],
        [$sat, $satE]),

    ...$pair('GC-OT-021', ['AR-OT-07', 'AR-OT-14', 'AR-OT-01', 'AR-MIN-09', 'AR-MIN-16', 'AR-MIN-19', 'AR-MIN-18', 'AR-DAY-07'], 'S1',
        [$in('08:30'), $out('17:30'), $manual('17:30', '19:00')],
        ['live' => 2, 'conflicts' => 1, 'days' => [$d => ['live' => 2, 'overtime' => ['normal' => 90], 'records' => [['early' => 0, 'worked' => 480], ['worked' => 30]]]]],
        ['live' => 2, 'conflicts' => 1, 'days' => [$e => ['live' => 2, 'overtime' => ['normal' => 90], 'worked_day' => 570, 'late_day' => 0, 'early_day' => 0, 'missed_day' => 0, 'records' => [['share' => 480, 'overtime_counted_on' => null], ['share' => 90, 'overtime' => ['normal' => 90], 'overtime_counted_on' => null]]]]]),

    ...$pair('GC-DAYMIN-008', ['AR-SPLIT-14', 'AR-SPLIT-04', 'AR-SPLIT-03', 'AR-MIN-19', 'AR-MIN-18', 'AR-DAY-07'], 'SP1',
        [$manual('08:00', '12:00'), $manual('14:08', '18:00')],
        ['live' => 2, 'conflicts' => 1, 'days' => [$d => ['live' => 2, 'records' => [['late' => 0, 'early' => 240, 'worked' => 240], ['late' => 0, 'early' => 0, 'worked' => 232]]]]],
        ['live' => 2, 'conflicts' => 1, 'days' => [$e => ['live' => 2, 'worked_day' => 472, 'late_day' => 0, 'early_day' => 0, 'missed_day' => 0, 'records' => [['share' => 240], ['share' => 232]]]]]),

    ...$pair('GC-DAYMIN-009', ['AR-SPLIT-14', 'AR-SPLIT-02', 'AR-SPLIT-04', 'AR-SPLIT-07', 'AR-MIN-19', 'AR-MIN-18', 'AR-DAY-07'], 'SP1',
        [$in('08:00'), $out('12:00'), $in('14:30'), $out('18:00'), $manual('18:30', '20:00')],
        ['live' => 2, 'conflicts' => 1, 'days' => [$d => ['live' => 2, 'records' => [['late' => 30, 'early' => 0, 'worked' => 450], ['late' => 270, 'early' => 0, 'worked' => 90]]]]],
        ['live' => 2, 'conflicts' => 1, 'days' => [$e => ['live' => 2, 'worked_day' => 540, 'late_day' => 30, 'early_day' => 0, 'missed_day' => 30]]]),

    ...$pair('GC-DAYMIN-011', ['AR-SPLIT-14', 'AR-SPLIT-02', 'AR-MIN-08', 'AR-MIN-16', 'AR-MIN-19', 'AR-MIN-18', 'AR-DAY-07'], 'SP6',
        [$manual('08:00', '12:00'), $manual('14:00', '18:00')],
        ['live' => 2, 'conflicts' => 1, 'days' => [$d => ['live' => 2, 'records' => [['late' => 0, 'early' => 240, 'worked' => 210], ['late' => 0, 'early' => 0, 'worked' => 210]]]]],
        ['live' => 2, 'conflicts' => 1, 'days' => [$e => ['live' => 2, 'worked_day' => 450, 'late_day' => 0, 'early_day' => 0, 'missed_day' => 0, 'records' => [['share' => 210], ['share' => 240]]]]]),

    ...$pair('GC-DAYMIN-012', ['AR-MIN-14', 'AR-MIN-08', 'AR-MIN-13', 'AR-MIN-16', 'AR-MIN-19', 'AR-MIN-18', 'AR-MIN-05', 'AR-DAY-07'], 'S1',
        [$in('08:30'), $manual('13:00', '17:30')],
        ['live' => 2, 'conflicts' => 1, 'days' => [$d => ['live' => 2, 'records' => [['late' => 0, 'early' => 0, 'worked' => 0], ['late' => 270, 'early' => 0, 'worked' => 210]]]]],
        ['live' => 2, 'conflicts' => 1, 'days' => [$e => ['live' => 2, 'worked_day' => 270, 'late_day' => 0, 'early_day' => 0, 'missed_day' => 0, 'records' => [['share' => 0], ['share' => 270]]]]]),

    ...$pair('GC-DAYMIN-014', ['AR-MIN-04', 'AR-BREAK-01', 'AR-MIN-08', 'AR-MIN-16', 'AR-MIN-19', 'AR-MIN-18'], 'S1',
        [$in('08:25'), $out('12:00'), $in('15:00'), $out('17:30')],
        ['live' => 1, 'conflicts' => 0, 'days' => [$d => ['live' => 1, 'late' => 0, 'early' => 0, 'worked' => 485]]],
        ['live' => 1, 'conflicts' => 0, 'days' => [$e => ['live' => 1, 'worked_day' => 485, 'late_day' => 0, 'early_day' => 0, 'missed_day' => 0, 'records' => [['share' => 485]]]]]),

    ...$pair('GC-DAYMIN-015', ['AR-SPLIT-14', 'AR-SPLIT-03', 'AR-MIN-08', 'AR-MIN-16', 'AR-MIN-19', 'AR-MIN-18', 'AR-DAY-07'], 'SP6',
        [$manual('08:00', '12:00'), $manual('14:30', '18:00')],
        ['live' => 2, 'conflicts' => 1, 'days' => [$d => ['live' => 2, 'records' => [['late' => 0, 'early' => 240, 'worked' => 210], ['late' => 30, 'early' => 0, 'worked' => 180]]]]],
        ['live' => 2, 'conflicts' => 1, 'days' => [$e => ['live' => 2, 'worked_day' => 420, 'late_day' => 30, 'early_day' => 0, 'missed_day' => 30, 'records' => [['share' => 210], ['share' => 210]]]]]),

    ...$pair('GC-DAYMIN-016', ['AR-SPLIT-14', 'AR-SPLIT-02', 'AR-SPLIT-04', 'AR-MIN-08', 'AR-MIN-16', 'AR-MIN-19', 'AR-MIN-18'], 'SP6',
        [$in('08:00'), $out('12:00'), $in('14:30'), $out('18:00')],
        ['live' => 1, 'conflicts' => 0, 'days' => [$d => ['live' => 1, 'late' => 30, 'early' => 0, 'worked' => 420]]],
        ['live' => 1, 'conflicts' => 0, 'days' => [$e => ['live' => 1, 'worked_day' => 420, 'late_day' => 30, 'early_day' => 0, 'missed_day' => 30, 'records' => [['share' => 420]]]]]),

    ...$pair('GC-DAYMIN-017', ['AR-SPLIT-14', 'AR-SPLIT-04', 'AR-SPLIT-03', 'AR-MIN-08', 'AR-MIN-16', 'AR-MIN-19', 'AR-MIN-18', 'AR-DAY-07'], 'SP6',
        [$manual('08:00', '12:00'), $manual('14:08', '18:00')],
        ['live' => 2, 'conflicts' => 1, 'days' => [$d => ['live' => 2, 'records' => [['late' => 0, 'early' => 240, 'worked' => 210], ['late' => 0, 'early' => 0, 'worked' => 202]]]]],
        ['live' => 2, 'conflicts' => 1, 'days' => [$e => ['live' => 2, 'worked_day' => 442, 'late_day' => 0, 'early_day' => 0, 'missed_day' => 0, 'records' => [['share' => 210], ['share' => 232]]]]]),

    ...$pair('GC-DAYMIN-018', ['AR-SPLIT-14', 'AR-SPLIT-02', 'AR-SPLIT-04', 'AR-MIN-16', 'AR-MIN-19', 'AR-MIN-18'], 'SP1',
        [$in('08:30'), $out('12:00'), $in('14:08'), $out('18:00')],
        ['live' => 1, 'conflicts' => 0, 'days' => [$d => ['live' => 1, 'late' => 38, 'early' => 0, 'worked' => 442]]],
        ['live' => 1, 'conflicts' => 0, 'days' => [$e => ['live' => 1, 'worked_day' => 442, 'late_day' => 30, 'early_day' => 0, 'missed_day' => 30, 'records' => [['share' => 442]]]]]),

    ...$pair('GC-DAYMIN-019', ['AR-SPLIT-14', 'AR-SPLIT-02', 'AR-SPLIT-04', 'AR-MIN-16', 'AR-MIN-19', 'AR-MIN-18'], 'SP6',
        [$in('08:00'), $out('12:30'), $in('14:30'), $out('18:00')],
        ['live' => 1, 'conflicts' => 0, 'days' => [$d => ['live' => 1, 'late' => 30, 'early' => 0, 'worked' => 420]]],
        ['live' => 1, 'conflicts' => 0, 'days' => [$e => ['live' => 1, 'worked_day' => 420, 'late_day' => 30, 'early_day' => 0, 'missed_day' => 30, 'records' => [['share' => 420]]]]]),

    ...$pair('GC-DAYMIN-020', ['AR-SPLIT-14', 'AR-SPLIT-02', 'AR-SPLIT-03', 'AR-SPLIT-05', 'AR-MIN-16', 'AR-MIN-19', 'AR-MIN-18', 'AR-DAY-07'], 'SP6',
        [$manual('08:00', '12:30'), $manual('14:30', '18:00')],
        ['live' => 2, 'conflicts' => 1, 'days' => [$d => ['live' => 2, 'records' => [['late' => 0, 'early' => 240, 'worked' => 210], ['late' => 30, 'early' => 0, 'worked' => 180]]]]],
        ['live' => 2, 'conflicts' => 1, 'days' => [$e => ['live' => 2, 'worked_day' => 420, 'late_day' => 30, 'early_day' => 0, 'missed_day' => 30, 'records' => [['share' => 210], ['share' => 210]]]]]),

    ...$pair('GC-DAYMIN-021', ['AR-SPLIT-14', 'AR-SPLIT-02', 'AR-SPLIT-04', 'AR-MIN-16', 'AR-MIN-19', 'AR-MIN-18'], 'SP6',
        [$in('08:00'), $out('11:30'), $in('14:00'), $out('18:00')],
        ['live' => 1, 'conflicts' => 0, 'days' => [$d => ['live' => 1, 'late' => 0, 'early' => 0, 'worked' => 420]]],
        ['live' => 1, 'conflicts' => 0, 'days' => [$e => ['live' => 1, 'worked_day' => 420, 'late_day' => 0, 'early_day' => 0, 'missed_day' => 0, 'records' => [['share' => 420]]]]]),

    ...$pair('GC-DAYMIN-022', ['AR-SPLIT-14', 'AR-SPLIT-02', 'AR-SPLIT-04', 'AR-MIN-16', 'AR-MIN-19', 'AR-MIN-18'], 'SP1',
        [$in('08:00'), $out('11:30'), $in('14:00'), $out('18:00')],
        ['live' => 1, 'conflicts' => 0, 'days' => [$d => ['live' => 1, 'late' => 0, 'early' => 0, 'worked' => 450]]],
        ['live' => 1, 'conflicts' => 0, 'days' => [$e => ['live' => 1, 'worked_day' => 450, 'late_day' => 0, 'early_day' => 0, 'missed_day' => 0, 'records' => [['share' => 450]]]]]),

    ...$pair('GC-DAYMIN-023', ['AR-SPLIT-14', 'AR-SPLIT-03', 'AR-MIN-16', 'AR-MIN-19', 'AR-MIN-18'], 'SP1',
        [$in('14:20'), $out('18:00')],
        ['live' => 1, 'conflicts' => 0, 'days' => [$d => ['live' => 1, 'late' => 20, 'early' => 0, 'worked' => 220]]],
        ['live' => 1, 'conflicts' => 0, 'days' => [$e => ['live' => 1, 'worked_day' => 220, 'late_day' => 20, 'early_day' => 0, 'missed_day' => 20, 'records' => [['share' => 220]]]]]),

    ...$pair('GC-DAYMIN-024', ['AR-SPLIT-14', 'AR-SPLIT-02', 'AR-SPLIT-04', 'AR-MIN-16', 'AR-MIN-19', 'AR-MIN-18'], 'SP1',
        [$in('08:00'), $out('11:30'), $in('13:00'), $out('13:30'), $in('14:20'), $out('18:00')],
        ['live' => 1, 'conflicts' => 0, 'days' => [$d => ['live' => 1, 'late' => 0, 'early' => 0, 'worked' => 430]]],
        ['live' => 1, 'conflicts' => 0, 'days' => [$e => ['live' => 1, 'worked_day' => 430, 'late_day' => 0, 'early_day' => 0, 'missed_day' => 0, 'records' => [['share' => 430]]]]]),

    ...$pair('GC-DAYMIN-025', ['AR-SPLIT-14', 'AR-SPLIT-02', 'AR-SPLIT-03', 'AR-SPLIT-05', 'AR-MIN-16', 'AR-MIN-19', 'AR-MIN-18', 'AR-DAY-07'], 'SP1',
        [$manual('08:00', '11:30'), $manual('13:00', '13:30'), $manual('14:20', '18:00')],
        ['live' => 3, 'conflicts' => 2, 'days' => [$d => ['live' => 3, 'records' => [['late' => 0, 'early' => 270, 'worked' => 210], ['late' => 0, 'early' => 240, 'worked' => 0], ['late' => 20, 'early' => 0, 'worked' => 220]]]]],
        ['live' => 3, 'conflicts' => 2, 'days' => [$e => ['live' => 3, 'worked_day' => 430, 'late_day' => 0, 'early_day' => 0, 'missed_day' => 0, 'records' => [['share' => 210], ['share' => 0], ['share' => 220]]]]]),

    ...$pair('GC-DAYMIN-026', ['AR-SPLIT-14', 'AR-SPLIT-04', 'AR-MIN-14', 'AR-MIN-05', 'AR-MIN-16', 'AR-MIN-19', 'AR-MIN-18'], 'SP1',
        [$in('08:00'), $out('12:00'), $in('14:30')],
        ['live' => 1, 'conflicts' => 0, 'days' => [$d => ['live' => 1, 'late' => 30, 'early' => 0, 'worked' => 0]]],
        ['live' => 1, 'conflicts' => 0, 'days' => [$e => ['live' => 1, 'worked_day' => 0, 'late_day' => 30, 'early_day' => 0, 'missed_day' => 30, 'records' => [['share' => 0]]]]]),

    ...$pair('GC-DAYMIN-027', ['AR-SPLIT-14', 'AR-SPLIT-03', 'AR-MIN-14', 'AR-MIN-05', 'AR-MIN-16', 'AR-MIN-19', 'AR-MIN-18', 'AR-DAY-07'], 'SP6',
        [$in('08:00'), $manual('14:30', '18:00')],
        ['live' => 2, 'conflicts' => 1, 'days' => [$d => ['live' => 2, 'records' => [['late' => 0, 'early' => 0, 'worked' => 0], ['late' => 30, 'early' => 0, 'worked' => 180]]]]],
        ['live' => 2, 'conflicts' => 1, 'days' => [$e => ['live' => 2, 'worked_day' => 180, 'late_day' => 0, 'early_day' => 0, 'missed_day' => 0, 'records' => [['share' => 0], ['share' => 180]]]]]),

    // The boundary: the GC-DAYMIN-001 punches the day before the date and on it.
    ...$pair('GC-DAYMIN-013', ['AR-MIN-19', 'AR-MIN-18', 'AR-MIN-08', 'AR-MIN-13', 'AR-MIN-16', 'AR-BREAK-02', 'AR-MIN-04'], 'S1',
        [$in('08:25'), $out('10:00'), $in('13:01'), $out('17:30')],
        ['live' => 2, 'conflicts' => 1, 'days' => [$dec31 => ['live' => 2, 'records' => [['late' => 0, 'early' => 450, 'worked' => 35], ['late' => 271, 'early' => 0, 'worked' => 209]]]]],
        ['live' => 2, 'conflicts' => 1, 'days' => [$jan1 => ['live' => 2, 'worked_day' => 364, 'late_day' => 0, 'early_day' => 0, 'missed_day' => 121, 'overtime' => [], 'records' => [['share' => 95], ['share' => 269]]]]],
        [$dec31, $jan1]),

    // R6b: the earlier record is dated 31 December, so the pair is read as before on both sides.
    ['id' => 'GC-OT-023', 'day' => $dec31, 'rule' => ['AR-MIN-17', 'AR-MIN-18', 'AR-OT-07', 'AR-MIN-19', 'AR-NIGHT-01'], 'source' => 'register', 'shift' => 'S5',
        'punches' => [$in('22:00'), $out('+1 06:30'), $manual('+1 06:00', '+1 18:00', 'manual', $jan1)],
        'expect' => ['live' => 2, 'days' => [
            $dec31 => ['live' => 1, 'class' => 'workday', 'overtime' => [], 'records' => [['late' => 0, 'early' => 0, 'worked' => 450]]],
            $jan1 => ['live' => 1, 'class' => 'workday', 'overtime' => [], 'records' => [['late' => 0, 'early' => 720, 'worked' => 660]]],
        ]]],

    // The two readings carry different dates in their punches, so this pair is written out.
    ...(function () use ($in, $out, $manual, $sat, $satE): array {
        $rules = ['AR-MIN-17', 'AR-OT-14', 'AR-OT-07', 'AR-OT-02', 'AR-MIN-19', 'AR-MIN-18', 'AR-NIGHT-01'];

        return [
            ['id' => 'GC-OT-022-pre', 'day' => '2026-10-16', 'rule' => $rules, 'source' => 'register', 'shift' => 'S5',
                'punches' => [$in('22:00'), $out('+1 06:30'), $manual('+1 06:00', '+1 10:00', 'manual', $sat)],
                'expect' => ['live' => 2, 'days' => [
                    '2026-10-16' => ['live' => 1, 'class' => 'workday', 'records' => [['worked' => 450]]],
                    $sat => ['live' => 1, 'class' => 'rest_day', 'overtime' => []],
                ]]],
            ['id' => 'GC-OT-022-post', 'day' => '2027-01-15', 'rule' => $rules, 'source' => 'register', 'shift' => 'S5',
                'punches' => [$in('22:00'), $out('+1 06:30'), $manual('+1 06:00', '+1 10:00', 'manual', $satE)],
                'expect' => ['live' => 2, 'days' => [
                    '2027-01-15' => ['live' => 1, 'class' => 'workday', 'worked_day' => 450],
                    $satE => ['live' => 1, 'class' => 'rest_day', 'overtime' => ['rest_day' => 210], 'worked_day' => 150, 'late_day' => 0, 'early_day' => 0, 'cross_date_overlap' => true],
                ]]],
        ];
    })(),
    // Mutation survivors, overtime group (TRIAGE 2026-12-04, G3). S1, entries 17:00 to 17:50 and 17:45 to 22:00 (45 minutes between check-ins: two records).
    //   pre   AR-OT-07: the longer (255 against 50) pays its own span, from the later of 17:30 and its check-in 17:45 to 22:00: 255 normal.
    //   post  AR-OT-14: one group, 17:00 to 22:00; the carrier is the longest with a shift, 17:45 to 22:00. Overtime from the later of 17:30 and the
    //         GROUP's check-in 17:00, to 22:00: 270 normal, none of it night (the window starts at 22:00). The shorter record is counted on place 2.
    ...$pair('GC-OT-024', ['AR-OT-14', 'AR-OT-07', 'AR-OT-01', 'AR-MIN-19', 'AR-MIN-18', 'AR-DAY-07'], 'S1',
        [$manual('17:00', '17:50'), $manual('17:45', '22:00')],
        ['live' => 2, 'days' => [$d => ['live' => 2, 'overtime' => ['normal' => 255]]]],
        ['live' => 2, 'days' => [$e => ['live' => 2, 'overtime' => ['normal' => 270], 'records' => [['overtime_counted_on' => 2], ['overtime' => ['normal' => 270], 'overtime_counted_on' => null]]]]]),

    // G5. S2 (every day of the week), Monday 2027-01-11: in 22:00, out 06:30 the next day, then an entry dated Tuesday 2027-01-12, 06:30 to 10:00.
    // The earlier record ends exactly when the entry begins. Touching is not overlap (AR-OT-07), so AR-MIN-17's clip does not apply and the
    // Tuesday is not flagged. Monday's overtime is 06:00 to 06:30, 30 normal (AR-OT-01; the Tuesday is a working day, so AR-OT-13 is not in play).
    ['id' => 'GC-OT-026', 'day' => '2027-01-11', 'rule' => ['AR-MIN-17', 'AR-OT-07', 'AR-OT-01', 'AR-MIN-19'], 'source' => 'register', 'shift' => 'S2',
        'punches' => [$in('22:00'), $out('+1 06:30'), $manual('+1 06:30', '+1 10:00', 'manual', '2027-01-12')],
        'expect' => ['live' => 2, 'days' => [
            '2027-01-11' => ['live' => 1, 'overtime' => ['normal' => 30]],
            '2027-01-12' => ['live' => 1, 'cross_date_overlap' => false],
        ]]],
];
