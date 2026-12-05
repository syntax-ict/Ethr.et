<?php

declare(strict_types=1);

/*
 * One record a day, breaks inside the day, duplicates, conflicts and
 * automatic punches, on S1, Tuesday 2026-10-13. DATA ONLY.
 */

$d = '2026-10-13';

$case = fn (string $id, array|string $rule, string $source, array $punches, array $expect, array $extra = []): array => [
    'id' => $id,
    'rule' => (array) $rule,
    'source' => $source,
    'shift' => 'S1',
    'punches' => $punches,
    'expect' => $expect,
    ...$extra,
];

$in = fn (string $at, string $method = 'web'): array => ['type' => 'in', 'at' => $at, 'method' => $method];
$out = fn (string $at, string $method = 'web'): array => ['type' => 'out', 'at' => $at, 'method' => $method];
$auto = fn (string $at, string $method = 'kiosk'): array => ['type' => 'auto', 'at' => $at, 'method' => $method];
$manual = fn (string $in, string $out, string $method = 'manual'): array => ['type' => 'manual', 'in' => $in, 'out' => $out, 'method' => $method];

return [
    // A break inside the day (05 PUNCH-011, PUNCH-012).
    $case('GC-BREAK-001', ['AR-BREAK-01', 'AR-BREAK-03', 'AR-MIN-04', 'AR-MIN-01'], '05 PUNCH-011', [$in('08:50'), $out('12:05'), $in('13:55'), $out('17:00')], [
        'conflicts' => 0,
        'days' => [$d => ['live' => 1, 'status' => 'late', 'late' => 20, 'worked' => 430, 'check_in' => '08:50', 'check_out' => '17:00', 'breaks' => ['out', 'in']]],
    ]),
    $case('GC-BREAK-002', 'AR-BREAK-01', '05 PUNCH-011', [$in('08:25'), $out('10:00'), $in('13:00')], [
        'conflicts' => 0,
        'days' => [$d => ['live' => 1, 'check_in' => '08:25', 'check_out' => null]],
    ]),
    $case('GC-BREAK-003', 'AR-BREAK-02', '05 PUNCH-012', [$in('08:25'), $out('10:00'), $in('13:01')], [
        'conflicts' => 1,
        'days' => [$d => ['live' => 2]],
    ]),
    $case('GC-BREAK-004', 'AR-BREAK-02', '05 PUNCH-012', [$in('08:25'), $out('16:00'), $in('17:45')], [
        'conflicts' => 1,
        'days' => [$d => ['live' => 2]],
    ]),
    $case('GC-BREAK-005', ['AR-BREAK-03', 'AR-MIN-04'], 'register', [$in('08:25'), $out('12:00'), $in('13:00'), $out('17:30')], [
        'conflicts' => 0,
        'days' => [$d => ['live' => 1, 'status' => 'present', 'early' => 0, 'worked' => 485, 'check_in' => '08:25', 'check_out' => '17:30']],
    ]),

    // Ruled 2026-12-01 (AR-CLOCK-06): each punch is cut to the minute, then the gap is taken. Out 10:00:50 and
    // back 13:01:10 are 10:00 and 13:01: a break of 181 minutes, so a second record and a conflict, where
    // the seconds used to make it 180 and reopen the day.
    $case('GC-BREAK-008', ['AR-CLOCK-06', 'AR-BREAK-02'], 'register', [$in('08:25'), $out('10:00:50'), $in('13:01:10')], [
        'conflicts' => 1,
        'days' => [$d => ['live' => 2]],
    ]),

    // Ruled 2026-12-01 (AR-BREAK-01 with AR-CLOCK-06): out 10:00:20 and back 10:00:50 are both 10:00, a gap of 0
    // minutes, which is inside the 180: the day reopens, with a break of no minutes.
    $case('GC-BREAK-009', ['AR-BREAK-01', 'AR-CLOCK-06'], 'register', [$in('08:25'), $out('10:00:20'), $in('10:00:50')], [
        'conflicts' => 0,
        'days' => [$d => ['live' => 1, 'check_in' => '08:25', 'check_out' => null, 'breaks' => ['out', 'in']]],
    ]),

    // Duplicates and the same arrival seen twice.
    $case('GC-DAY-001', ['AR-DAY-02'], '05 PUNCH-008', [$in('08:25', 'mobile'), $in('08:50', 'kiosk')], [
        'outcomes' => ['ok', 'duplicate'],
        'conflicts' => 0,
        'days' => [$d => ['live' => 1, 'status' => 'present', 'check_in' => '08:25']],
    ]),
    $case('GC-DAY-002', ['AR-DAY-04'], '05 PUNCH-007', [$in('08:25'), $out('17:30', 'kiosk'), $out('17:32', 'mobile')], [
        'outcomes' => ['ok', 'ok', 'duplicate'],
        'days' => [$d => ['live' => 1, 'check_out' => '17:30']],
    ]),
    $case('GC-DAY-003', ['AR-DAY-05'], '05 PUNCH-007', [$in('08:25'), $out('17:30', 'kiosk'), $out('18:00', 'mobile')], [
        'outcomes' => ['ok', 'ok', 'refused:no_open_check_in'],
        'days' => [$d => ['live' => 1, 'check_out' => '17:30']],
    ]),
    $case('GC-DAY-004', ['AR-DAY-05'], '05 ATT-006', [$out('17:30')], [
        'outcomes' => ['refused:no_open_check_in'],
        'live' => 0,
    ]),
    // Two methods within 5 minutes are merged (05 CON-002: "earliest check-in
    // and latest check-out kept, the other voided, no conflict"). No document
    // says what the second punch is answered with, so no outcome is asserted
    // here: a first draft typed `duplicate` with no source, and that value was
    // withdrawn at review on 2026-11-28 (BASELINE 25bp), before any figure
    // was reported from it.
    $case('GC-DAY-005', ['AR-DAY-03'], '05 CON-002', [$in('08:25', 'mobile'), $in('08:28', 'kiosk')], [
        'conflicts' => 0,
        'days' => [$d => ['live' => 1, 'check_in' => '08:25']],
    ]),
    $case('GC-DAY-006', ['AR-DAY-03'], 'register', [$in('08:25', 'mobile'), $in('08:30', 'kiosk')], [
        'conflicts' => 0,
        'days' => [$d => ['live' => 1, 'check_in' => '08:25']],
    ]),
    $case('GC-DAY-007', ['AR-DAY-02'], 'register', [$in('08:25', 'mobile'), $in('08:31', 'kiosk')], [
        'outcomes' => ['ok', 'duplicate'],
        'conflicts' => 0,
        'days' => [$d => ['live' => 1, 'check_in' => '08:25']],
    ]),
    $case('GC-DAY-008', ['AR-DAY-07'], '05 CON-001', [$in('08:30'), $manual('08:45', '17:30')], [
        'conflicts' => 1,
        'days' => [$d => ['live' => 2]],
    ]),
    $case('GC-DAY-009', ['AR-DAY-03', 'AR-DAY-07'], '05 MAN-003', [$in('08:30'), $manual('08:33', '17:30')], [
        'conflicts' => 0,
        'days' => [$d => ['live' => 1, 'check_in' => '08:30', 'check_out' => '17:30']],
    ]),
    $case('GC-DAY-010', ['AR-DAY-01'], '05 ATT-007', [
        ['type' => 'in', 'at' => '08:25', 'method' => 'web', 'key' => 'retry-1'],
        ['type' => 'in', 'at' => '08:25', 'method' => 'web', 'key' => 'retry-1'],
    ], [
        'outcomes' => ['ok', 'duplicate'],
        'days' => [$d => ['live' => 1]],
    ]),
    $case('GC-DAY-011', ['AR-DAY-06'], '05 PUNCH-004', [$auto('08:25'), $auto('08:27'), $auto('17:30')], [
        'outcomes' => ['ok', 'duplicate', 'ok'],
        'days' => [$d => ['live' => 1, 'check_in' => '08:25', 'check_out' => '17:30']],
    ]),

    // Ruled 2026-12-01 (AR-DAY-12): "within 5 minutes" includes exactly 5 minutes, measured between the cut minutes.
    // An Automatic punch exactly 5 minutes after the check-in is a repeat of the arrival, not a check-out.
    $case('GC-DAY-022', ['AR-DAY-12', 'AR-DAY-06', 'AR-CLOCK-06'], 'register', [$in('08:00:30'), $auto('08:05:10')], [
        'outcomes' => ['ok', 'duplicate'],
        'days' => [$d => ['live' => 1, 'check_in' => '08:00', 'check_out' => null]],
    ]),
    $case('GC-DAY-023', ['AR-DAY-12', 'AR-DAY-06', 'AR-CLOCK-06'], 'register', [$in('08:00:00'), $auto('08:05:59')], [
        'outcomes' => ['ok', 'duplicate'],
        'days' => [$d => ['live' => 1, 'check_in' => '08:00', 'check_out' => null]],
    ]),
    // One minute past the window the Automatic punch is a check-out.
    $case('GC-DAY-024', ['AR-DAY-12', 'AR-DAY-06'], 'register', [$in('08:00:00'), $auto('08:06:00')], [
        'outcomes' => ['ok', 'ok'],
        'days' => [$d => ['live' => 1, 'check_in' => '08:00', 'check_out' => '08:06']],
    ]),

    // Ruled 2026-12-01 (AR-DAY-02): "under one minute" is the same cut minute. A same-method tap that straddles a
    // minute boundary is a repeat of the arrival (AR-DAY-03), answered "already checked in", not a duplicate.
    $case('GC-DAY-025', ['AR-DAY-02', 'AR-DAY-03', 'AR-CLOCK-06'], 'register', [$in('07:55:39'), $in('07:56:14')], [
        'outcomes' => ['ok', 'ok'],
        'days' => [$d => ['live' => 1, 'check_in' => '07:55', 'check_out' => null]],
    ]),
    $case('GC-DAY-026', ['AR-DAY-02', 'AR-CLOCK-06'], 'register', [$in('07:55:10'), $in('07:55:50')], [
        'outcomes' => ['ok', 'duplicate'],
        'days' => [$d => ['live' => 1, 'check_in' => '07:55', 'check_out' => null]],
    ]),

    // Ruled 2026-12-01 (AR-DAY-02): a duplicate is judged per method, from every tap on the day's record, not from
    // the tap that survived a merge. The kiosk tap and the phone tap merge; a later kiosk or phone tap in the
    // same cut minute as its own method's earlier tap is a duplicate.
    $case('GC-DAY-027', ['AR-DAY-02', 'AR-DAY-03', 'AR-CLOCK-06'], 'register', [$in('08:00:10', 'kiosk'), $in('08:00:40', 'mobile'), $in('08:00:55', 'kiosk')], [
        'outcomes' => ['ok', 'ok', 'duplicate'],
        'days' => [$d => ['live' => 1, 'check_in' => '08:00', 'check_out' => null]],
    ]),
    $case('GC-DAY-028', ['AR-DAY-02', 'AR-DAY-03', 'AR-CLOCK-06'], 'register', [$in('08:00:10', 'kiosk'), $in('08:00:40', 'mobile'), $in('08:00:58', 'mobile')], [
        'outcomes' => ['ok', 'ok', 'duplicate'],
        'days' => [$d => ['live' => 1, 'check_in' => '08:00', 'check_out' => null]],
    ]),
    // A queued phone tap and a live phone tap are two methods: in one minute they are a repeat of the arrival.
    $case('GC-DAY-029', ['AR-DAY-02', 'AR-DAY-03', 'AR-CLOCK-06'], 'register', [$in('08:00:10', 'offline_mobile'), $in('08:00:40', 'mobile')], [
        'outcomes' => ['ok', 'ok'],
        'days' => [$d => ['live' => 1, 'check_in' => '08:00', 'check_out' => null]],
    ]),
    // Ruled 2026-12-05 (AR-DAY-16): a check-out in the same cut minute as the open record's check-in is a double
    // tap, answered as a duplicate; the day stays open. 08:25:10 and 08:25:40 are both 08:25 (AR-CLOCK-06), so the
    // second punch is a duplicate; the real departure at 17:30:20 is cut to 17:30 and closes the one record.
    $case('GC-DAY-030', ['AR-DAY-16', 'AR-CLOCK-06'], 'register', [$in('08:25:10'), $out('08:25:40'), $out('17:30:20')], [
        'outcomes' => ['ok', 'duplicate', 'ok'],
        'conflicts' => 0,
        'days' => [$d => ['live' => 1, 'check_in' => '08:25', 'check_out' => '17:30']],
    ]),
    // One cut minute later is a departure, not a double tap: 08:00:50 and 08:01:05 are 08:00 and 08:01 (AR-CLOCK-06),
    // different minutes, so the record closes at 08:01 (AR-CLOCK-04: a span of 1 minute).
    $case('GC-DAY-031', ['AR-DAY-16', 'AR-CLOCK-06', 'AR-CLOCK-04'], 'register', [$in('08:00:50'), $out('08:01:05')], [
        'outcomes' => ['ok', 'ok'],
        'days' => [$d => ['live' => 1, 'check_in' => '08:00', 'check_out' => '08:01']],
    ]),
    // The double tap with nothing after it: the record is left open, not closed at its own check-in.
    $case('GC-DAY-032', ['AR-DAY-16', 'AR-CLOCK-06'], 'register', [$in('08:25:10'), $out('08:25:40')], [
        'outcomes' => ['ok', 'duplicate'],
        'days' => [$d => ['live' => 1, 'check_in' => '08:25', 'check_out' => null]],
    ]),

    // Ruled 2026-12-05 (AR-DAY-16 widened): a check-out is a double tap when it is in the same cut minute as ANY
    // check-in tap the open record carries, not only the record's own check-in. A kiosk tap at 08:00:10 and a
    // phone tap at 08:03:20 are one arrival (AR-DAY-03), the record stays 08:00; a phone check-out at 08:03:50 is
    // in the phone tap's minute (08:03), so a duplicate and the record stays open. The departure at 17:00:20
    // closes the one record from 08:00 to 17:00.
    $case('GC-DAY-033', ['AR-DAY-16', 'AR-DAY-03', 'AR-CLOCK-06'], 'register', [$in('08:00:10', 'kiosk'), $in('08:03:20', 'mobile'), $out('08:03:50', 'mobile'), $out('17:00:20', 'kiosk')], [
        'outcomes' => ['ok', 'ok', 'duplicate', 'ok'],
        'conflicts' => 0,
        'days' => [$d => ['live' => 1, 'check_in' => '08:00', 'check_out' => '17:00']],
    ]),
    // The boundary: a check-out at 08:04:00 is one cut minute after the merged tap (08:03), so a departure and it
    // closes the record at 08:04.
    $case('GC-DAY-034', ['AR-DAY-16', 'AR-DAY-03', 'AR-CLOCK-06'], 'register', [$in('08:00:10', 'kiosk'), $in('08:03:20', 'mobile'), $out('08:04:00', 'mobile')], [
        'outcomes' => ['ok', 'ok', 'ok'],
        'conflicts' => 0,
        'days' => [$d => ['live' => 1, 'check_in' => '08:00', 'check_out' => '08:04']],
    ]),
    // A return from a break is a check-in tap the record carries (AR-BREAK-01: out 12:00, back 13:00 is a gap of
    // 60 minutes, inside 180, before the shift's end). Back at 13:00:10 and out at 13:00:45 are the same cut
    // minute, so the check-out is a double tap and the record stays open; the departure at 17:00:20 closes one
    // record from 08:00 to 17:00 with the one break.
    $case('GC-DAY-035', ['AR-DAY-16', 'AR-BREAK-01', 'AR-CLOCK-06'], 'register', [$in('08:00:10'), $out('12:00:20'), $in('13:00:10'), $out('13:00:45'), $out('17:00:20')], [
        'outcomes' => ['ok', 'ok', 'ok', 'duplicate', 'ok'],
        'conflicts' => 0,
        'days' => [$d => ['live' => 1, 'check_in' => '08:00', 'check_out' => '17:00', 'breaks' => ['out', 'in']]],
    ]),
    // The boundary after a return: out at 13:01:05 is one cut minute after the return (13:00), a departure.
    $case('GC-DAY-036', ['AR-DAY-16', 'AR-BREAK-01', 'AR-CLOCK-06'], 'register', [$in('08:00:10'), $out('12:00:20'), $in('13:00:10'), $out('13:01:05')], [
        'outcomes' => ['ok', 'ok', 'ok', 'ok'],
        'conflicts' => 0,
        'days' => [$d => ['live' => 1, 'check_in' => '08:00', 'check_out' => '13:01', 'breaks' => ['out', 'in']]],
    ]),
    // A repeat answered "already checked in": the same method taps again in another cut minute within 5 minutes
    // (AR-DAY-03), and the check-out falls in that repeat's minute (08:03).
    $case('GC-DAY-037', ['AR-DAY-16', 'AR-DAY-03', 'AR-CLOCK-06'], 'register', [$in('08:00:10'), $in('08:03:30'), $out('08:03:50'), $out('17:00:20')], [
        'outcomes' => ['ok', 'ok', 'duplicate', 'ok'],
        'conflicts' => 0,
        'days' => [$d => ['live' => 1, 'check_in' => '08:00', 'check_out' => '17:00']],
    ]),
    // A check-in tap more than 5 minutes after the record's check-in, answered "already checked in" (AR-DAY-02), is
    // not an arrival and is not compared (AR-DAY-16): in at 08:00:10, an IN by mistake at 17:00:05, then the OUT at
    // 17:00:30 is the person's departure and closes the record at 17:00. The wrong-button IN is answered as a
    // duplicate and adds nothing.
    $case('GC-DAY-038', ['AR-DAY-16', 'AR-DAY-02', 'AR-CLOCK-06'], 'register', [$in('08:00:10'), $in('17:00:05'), $out('17:00:30')], [
        'outcomes' => ['ok', 'duplicate', 'ok'],
        'conflicts' => 0,
        'days' => [$d => ['live' => 1, 'check_in' => '08:00', 'check_out' => '17:00']],
    ]),

    // Automatic check-out at the end of the shift (05 AUTO-001, AUTO-002).
    $case('GC-AUTO-001', ['AR-AUTO-01', 'AR-MIN-04'], '05 AUTO-001', [$in('08:30')], [
        'days' => [$d => ['live' => 1, 'check_out' => '17:30', 'worked' => 480, 'metadata' => ['auto_checkout' => true]]],
    ], ['setup' => ['auto_checkout' => 120], 'auto_run_at' => '19:35']),
    $case('GC-AUTO-002', 'AR-AUTO-01', 'register', [$in('08:30')], [
        'days' => [$d => ['live' => 1, 'check_out' => null]],
    ], ['setup' => ['auto_checkout' => 120], 'auto_run_at' => '19:29']),
    $case('GC-AUTO-003', 'AR-AUTO-02', '05 AUTO-002', [$in('18:00')], [
        'days' => [$d => ['live' => 1, 'check_out' => null]],
    ], ['setup' => ['auto_checkout' => 120], 'auto_run_at' => '20:35']),

    // Added 2026-11-28 after the independent review of the oracle (BASELINE 25bq).
    // Ruled 2026-12-01 (AR-NIGHT-05): a check-in at or after the shift's end is not closed
    // automatically. It was marked undecided with check_out 17:30, a literal reading that
    // neither the engine nor the oracle shared; the ruling is the engine's behaviour, so the
    // value is now null.
    $case('GC-AUTO-004', ['AR-NIGHT-05', 'AR-AUTO-02'], 'register', [$in('17:30:00')], [
        'days' => [$d => ['live' => 1, 'check_out' => null]],
    ], ['setup' => ['auto_checkout' => 120], 'auto_run_at' => '20:00']),
    // Ruled 2026-12-01 (AR-NIGHT-05, AR-AUTO-02): the record from 17:30 stays open through the job, and an
    // Automatic punch at 23:45 then closes it.
    $case('GC-AUTO-007', ['AR-NIGHT-05', 'AR-AUTO-02', 'AR-DAY-06'], 'register', [$in('17:30:00'), $auto('23:45')], [
        'outcomes' => ['ok', 'ok'],
        'days' => [$d => ['live' => 1, 'check_in' => '17:30', 'check_out' => '23:45']],
    ], ['setup' => ['auto_checkout' => 120], 'auto_runs' => ['20:00']]),
    // Ruled 2026-12-01 (AR-NIGHT-05): a record with no shift is never closed automatically by the job.
    $case('GC-AUTO-008', ['AR-NIGHT-05', 'AR-AUTO-01', 'AR-SHIFT-06'], 'register', [$in('08:30')], [
        'days' => [$d => ['live' => 1, 'status' => 'pending', 'check_out' => null]],
    ], ['shift' => null, 'setup' => ['auto_checkout' => true], 'auto_run_at' => '23:00']),
    // Ruled 2026-12-01 (AR-AUTO-04 a, d): the job closed the day at 17:30; an Automatic punch at 17:33 replaces
    // that check-out, and AR-DAY-04's 5 minutes do not apply to an automatic check-out. The cleared mark (d) is asserted in AutoCheckoutReplacementTest: the engine removes the key, which a hand value cannot tell from false.
    $case('GC-AUTO-009', ['AR-AUTO-04', 'AR-AUTO-03', 'AR-DAY-04'], 'register', [$in('08:30'), $auto('17:33')], [
        'outcomes' => ['ok', 'ok'],
        'days' => [$d => ['live' => 1, 'check_out' => '17:33']],
    ], ['setup' => ['auto_checkout' => 0], 'auto_runs' => ['17:31']]),
    // Ruled 2026-12-01 (AR-AUTO-04 b): exactly 6 hours after the shift's end (23:30:00 on S1) is still inside.
    $case('GC-AUTO-010', ['AR-AUTO-04', 'AR-NIGHT-05', 'AR-MIN-04'], 'register', [$in('08:30'), $auto('23:30:00')], [
        'outcomes' => ['ok', 'ok'],
        'days' => [$d => ['live' => 1, 'check_out' => '23:30', 'worked' => 840, 'overtime' => ['normal' => 270, 'night' => 90]]],
    ], ['setup' => ['auto_checkout' => 120], 'auto_runs' => ['19:35']]),
    // Ruled 2026-12-01 (AR-AUTO-04 b): one minute later the window has closed; the Automatic punch is a new arrival
    // beside the automatically closed record, a second record and a conflict.
    $case('GC-AUTO-011', ['AR-AUTO-04', 'AR-NIGHT-05', 'AR-BREAK-02'], 'register', [$in('08:30'), $auto('23:31')], [
        'outcomes' => ['ok', 'ok'],
        'live' => 2,
        'conflicts' => 1,
        'days' => [$d => ['records' => [['check_in' => '08:30', 'check_out' => '17:30'], ['check_in' => '23:31', 'check_out' => null]]]],
    ], ['setup' => ['auto_checkout' => 120], 'auto_runs' => ['19:35']]),
    // Ruled 2026-12-01 (AR-AUTO-04 c): with a later record of the person's on the day, the automatic check-out is
    // not replaced and the check-out is refused.
    $case('GC-AUTO-012', ['AR-AUTO-04', 'AR-DAY-05'], 'register', [$in('08:30'), $manual('20:00', '21:00'), $out('22:00')], [
        'outcomes' => ['ok', 'ok', 'refused:no_open_check_in'],
        'live' => 2,
        'days' => [$d => ['records' => [['check_in' => '08:30', 'check_out' => '17:30'], ['check_in' => '20:00', 'check_out' => '21:00']]]],
    ], ['setup' => ['auto_checkout' => 120], 'auto_runs' => ['19:35']]),
    // A record left open overnight does not absorb the next morning's arrival (AR-DAY-09).
    $case('GC-DAY-012', 'AR-DAY-09', 'register', [$in('19:00'), $in('+1 08:25')], [
        'outcomes' => ['ok', 'ok'],
        'live' => 2,
        'days' => [
            $d => ['live' => 1, 'check_in' => '19:00', 'check_out' => null],
            '2026-10-14' => ['live' => 1, 'status' => 'present', 'check_in' => '08:25'],
        ],
    ]),
    // The 5 minutes of AR-DAY-07 are measured between check-ins only (AR-DAY-08,
    // ruled 2026-11-30). A check-out near a punch of the day does not make an
    // entry the same record. Each of these three would merge under an any-punch
    // reading, which was built and rejected; the near case is GC-DAY-009.
    // An entered check-out 2 minutes from a live check-in that is still open.
    $case('GC-DAY-013', ['AR-DAY-07', 'AR-DAY-08'], 'register', [$in('08:30'), $manual('06:00', '08:28')], [
        'conflicts' => 1,
        'days' => [$d => ['live' => 2]],
    ]),
    // An entered check-in 4 minutes after a record's check-out: the next session.
    $case('GC-DAY-014', ['AR-DAY-07', 'AR-DAY-08'], 'register', [$in('08:00'), $out('12:00'), $manual('12:04', '17:00')], [
        'conflicts' => 1,
        'days' => [$d => ['live' => 2]],
    ]),
    // The departures match and the arrivals are 30 minutes apart.
    $case('GC-DAY-015', ['AR-DAY-07', 'AR-DAY-08'], 'register', [$in('08:30'), $out('17:00'), $manual('08:00', '17:00')], [
        'conflicts' => 1,
        'days' => [$d => ['live' => 2]],
    ]),
    // Changed 2026-12-01 by AR-CLOCK-06: the punches are cut to the minute (17:21:19 is 17:21, 07:21:23 is 07:21,
    // 08:23:06 is 08:23), so the entry is worth 2 minutes, not 1, and the day 483, 481 or 540, not 482, 481 or 539.
    // The asserted fields (live, conflicts) do not move.
    // Two records that overlap on one day: a far entry kept by AR-DAY-07 and AR-DAY-08
    // beside a live record. Per record, AR-MIN-04 gives the entry 2 worked minutes
    // (07:21 to 08:23 is 62, less the 60 minute break) and the live record 481, or 541 if the break is
    // taken once a day (AR-MIN-08); the case format compares a records list whole, so
    // they are not asserted here. What the DAY is worth is AR-MIN-09, which was Undecided when this case
    // was written and is Decided from 2027-01-01 (the day 540, GC-DAYMIN-002-post; before that date,
    // AR-MIN-18). This case keeps its date before that one and asserts no day figure.
    $case('GC-DAY-016', ['AR-DAY-07', 'AR-DAY-08', 'AR-MIN-09'], 'register', [$in('08:20:00'), $out('17:21:19'), $manual('07:21:23', '08:23:06')], [
        'conflicts' => 1,
        'days' => [$d => ['live' => 2]],
    ]),

    // Added 2026-11-30 from the triage of the mutation run (docs/audit/MUTATION-ENGINE-TRIAGE-2026-11-30.md).
    // Each case below was typed from the register by two authors who had not seen the engine, and carries only
    // the fields on which both agreed. Fields they could not settle are left out on purpose.

    // Mutation survivors 654, 696 (MUTATION-RUN-2026-11-30). H-01.
    // The 14 hours of AR-NIGHT-02 are written for yesterday's record, so nothing limits how late an Automatic
    // punch closes a record of today's date.
    $case('GC-DAY-017', ['AR-DAY-06', 'AR-MIN-04', 'AR-OT-01', 'AR-OT-03'], 'register', [$in('08:30'), $auto('23:45')], [
        'outcomes' => ['ok', 'ok'],
        'days' => [$d => ['live' => 1, 'check_out' => '23:45', 'worked' => 855, 'overtime' => ['normal' => 270, 'night' => 105]]],
    ]),
    // Mutation survivors 887 (MUTATION-RUN-2026-11-30). H-02.
    // The kept check-in is the earlier one, 08:43, and the day is rated on it. No outcome is asserted: AR-DAY-03
    // does not state what the second punch is told.
    $case('GC-DAY-018', ['AR-DAY-03', 'AR-STATUS-01', 'AR-MIN-01'], 'register', [$in('08:43'), $in('08:47', 'biometric')], [
        'live' => 1,
        'days' => [$d => ['status' => 'present', 'late' => 0, 'check_in' => '08:43']],
    ]),
    // Mutation survivors 818 (MUTATION-RUN-2026-11-30). H-05.
    // A manual entry is not a live check-in, so it does not reopen the closed morning: a second record and a
    // conflict. The worked minutes of the two records are not asserted (AR-MIN-08 is Undecided).
    $case('GC-DAY-019', ['AR-DAY-07'], 'register', [$in('08:25'), $out('10:00'), $manual('11:00', '17:30')], [
        'live' => 2,
        'conflicts' => 1,
        'days' => [$d => ['records' => [
            ['check_in' => '08:25', 'check_out' => '10:00'],
            ['check_in' => '11:00', 'check_out' => '17:30'],
        ]]],
    ]),
    // Mutation survivors 818 (MUTATION-RUN-2026-11-30). H-06.
    // A record still open from yesterday does not absorb today's arrival (AR-DAY-09), and the later check-in is
    // a return from a break on today's record. No break list is asserted: no rule says which open record the
    // 08:00 check-out closes.
    $case('GC-DAY-020', ['AR-DAY-09', 'AR-BREAK-01'], 'register', [
        $in('-1 22:00'), $in('07:00'), $out('08:00'), $in('09:00'),
    ], [
        'live' => 2,
        'conflicts' => 0,
        'days' => [$d => ['live' => 1, 'check_in' => '07:00', 'check_out' => null]],
    ]),
    // Mutation survivors 161, 169, 975 (MUTATION-RUN-2026-11-30). H-16.
    // A check-out sent again with its key is a duplicate and changes nothing, ten minutes later or not.
    $case('GC-DAY-021', ['AR-DAY-01'], 'register', [
        $in('08:25'), [...$out('17:30'), 'key' => 'K'], [...$out('17:40'), 'key' => 'K'],
    ], [
        'outcomes' => ['ok', 'ok', 'duplicate'],
        'days' => [$d => ['check_out' => '17:30']],
    ]),

    // Mutation survivors 696 (MUTATION-RUN-2026-11-30). H-12.
    // After the job has closed the day at 17:30, the person's own later check-out replaces that closing
    // (AR-AUTO-03). Needs the job to run between the punches (`auto_runs`).
    $case('GC-AUTO-005', ['AR-AUTO-01', 'AR-AUTO-03', 'AR-MIN-04', 'AR-OT-01', 'AR-OT-03'], 'register', [$in('08:30'), $out('23:45')], [
        'outcomes' => ['ok', 'ok'],
        'days' => [$d => ['live' => 1, 'check_out' => '23:45', 'worked' => 855, 'overtime' => ['normal' => 270, 'night' => 105]]],
    ], ['setup' => ['auto_checkout' => 120], 'auto_runs' => ['19:35']]),
    // Mutation survivors 726 (MUTATION-RUN-2026-11-30). H-13.
    // An earlier day with its own closed record does not stop today's own check-out from replacing the
    // automatic one. The flag that marks the record as automatically closed is not asserted: both authors
    // needed an assumption the register does not make.
    $case('GC-AUTO-006', ['AR-DAY-09', 'AR-AUTO-01', 'AR-AUTO-03', 'AR-MIN-04', 'AR-OT-01'], 'register', [
        $in('-1 08:30'), $out('-1 17:30'), $in('08:30'), $out('19:40'),
    ], [
        'outcomes' => ['ok', 'ok', 'ok', 'ok'],
        'days' => [$d => ['check_out' => '19:40', 'worked' => 610, 'overtime' => ['normal' => 130]]],
    ], ['setup' => ['auto_checkout' => 120], 'auto_runs' => ['19:35']]),

    // Mutation survivors 184, 975 (MUTATION-RUN-2026-11-30). H-14.
    // The morning check-out sent again, with its own key, after the return from the break: a duplicate. The
    // day stays open on its afternoon check-in.
    $case('GC-BREAK-006', ['AR-DAY-01', 'AR-BREAK-01', 'AR-BREAK-03', 'AR-MIN-05'], 'register', [
        [...$in('08:25'), 'key' => 'k0'], [...$out('12:00'), 'key' => 'kOut'], [...$in('13:00'), 'key' => 'kIn'], [...$out('12:00'), 'key' => 'kOut'],
    ], [
        'outcomes' => ['ok', 'ok', 'ok', 'duplicate'],
        'live' => 1,
        'days' => [$d => ['check_out' => null, 'status' => 'present', 'worked' => 0, 'breaks' => ['out', 'in']]],
    ]),
    // Mutation survivors 488 (MUTATION-RUN-2026-11-30). H-17.
    // The return's key sent again two days later is still a duplicate: the register gives a key no lifetime
    // (both authors read AR-DAY-01 that way).
    $case('GC-BREAK-007', ['AR-DAY-01', 'AR-BREAK-01'], 'register', [
        [...$in('08:25'), 'key' => 'k0'], [...$out('12:00'), 'key' => 'kOut'], [...$in('13:00'), 'key' => 'kIn'], [...$in('+2 13:00'), 'key' => 'kIn'],
    ], [
        'outcomes' => ['ok', 'ok', 'ok', 'duplicate'],
        'live' => 1,
        'days' => ['2026-10-15' => ['live' => 0]],
    ]),
];
