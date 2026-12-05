<?php

declare(strict_types=1);

/*
 * Split shifts (register section 11, AR-SPLIT-01 to 13). Every value is typed
 * by hand from docs/ATTENDANCE-RULES.md before the engine or the oracle was
 * asked. DATA ONLY.
 *
 * SP1 is 08:00 to 12:00 and 14:00 to 18:00, grace 10, early departure 15, no
 * break, Monday to Friday; a 120 minute gap, 480 scheduled. SP2 is its night
 * form, 18:00 to 22:00 and 23:00 to 04:00 the day after; SP3 is 08:00 to 12:00
 * and 16:00 to 20:00. Tuesday 2026-10-13 unless a case names another day.
 */

$d = '2026-10-13';

$case = fn (string $id, array|string $rule, string $source, string $shift, array $punches, array $expect, array $extra = []): array => [
    'id' => $id,
    'rule' => (array) $rule,
    'source' => $source,
    'shift' => $shift,
    'punches' => $punches,
    'expect' => $expect,
    ...$extra,
];

$in = fn (string $at, string $method = 'web'): array => ['type' => 'in', 'at' => $at, 'method' => $method];
$out = fn (string $at, string $method = 'web'): array => ['type' => 'out', 'at' => $at, 'method' => $method];
$auto = fn (string $at, string $method = 'kiosk'): array => ['type' => 'auto', 'at' => $at, 'method' => $method];

return [
    // A full day, and what a person rejoining costs (AR-SPLIT-02, AR-SPLIT-04).
    $case('GC-SPLIT-001', ['AR-SPLIT-02', 'AR-SPLIT-04', 'AR-BREAK-01'], 'register', 'SP1', [$in('08:00'), $out('12:00'), $in('14:00'), $out('18:00')], [
        'conflicts' => 0,
        'days' => [$d => ['live' => 1, 'status' => 'present', 'late' => 0, 'early' => 0, 'worked' => 480, 'check_in' => '08:00', 'check_out' => '18:00', 'breaks' => ['out', 'in'], 'overtime' => []]],
    ]),
    // Out 11:30 and back 13:45 is 600 - 150 = 450, and 13:45 is before 14:00 so nobody is late.
    $case('GC-SPLIT-002', ['AR-SPLIT-02', 'AR-SPLIT-07'], 'register', 'SP1', [$in('08:00'), $out('11:30'), $in('13:45'), $out('18:00')], [
        'conflicts' => 0,
        'days' => [$d => ['live' => 1, 'status' => 'present', 'late' => 0, 'early' => 0, 'worked' => 450, 'check_in' => '08:00', 'check_out' => '18:00', 'breaks' => ['out', 'in']]],
    ]),
    // Back at 14:30: 600 - 150 = 450, late 30 counted from 14:00 (AR-SPLIT-04).
    $case('GC-SPLIT-003', ['AR-SPLIT-04', 'AR-SPLIT-02'], 'register', 'SP1', [$in('08:00'), $out('12:00'), $in('14:30'), $out('18:00')], [
        'conflicts' => 0,
        'days' => [$d => ['live' => 1, 'status' => 'late', 'late' => 30, 'early' => 0, 'worked' => 450]],
    ]),
    // In at 08:30 (late 30) and back at 14:20 (late 20): 50. 570 - 140 = 430.
    $case('GC-SPLIT-004', ['AR-SPLIT-04', 'AR-MIN-01', 'AR-SPLIT-02'], 'register', 'SP1', [$in('08:30'), $out('12:00'), $in('14:20'), $out('18:00')], [
        'conflicts' => 0,
        'days' => [$d => ['live' => 1, 'status' => 'late', 'late' => 50, 'early' => 0, 'worked' => 430]],
    ]),
    // Back at 14:08: within grace, present, late 0; 600 - 128 = 472.
    $case('GC-SPLIT-005', ['AR-SPLIT-04', 'AR-STATUS-01'], 'register', 'SP1', [$in('08:00'), $out('12:00'), $in('14:08'), $out('18:00')], [
        'days' => [$d => ['live' => 1, 'status' => 'present', 'late' => 0, 'early' => 0, 'worked' => 472]],
    ]),
    // Back at exactly 14:10: not later than 14:00 plus grace, so present (AR-STATUS-01 reading, "at or before").
    $case('GC-SPLIT-006', ['AR-SPLIT-04', 'AR-STATUS-01'], 'register', 'SP1', [$in('08:00'), $out('12:00'), $in('14:10'), $out('18:00')], [
        'days' => [$d => ['live' => 1, 'status' => 'present', 'late' => 0, 'early' => 0, 'worked' => 470]],
    ]),
    // Back at 14:11: one minute past grace, late 11 counted from 14:00.
    $case('GC-SPLIT-007', ['AR-SPLIT-04', 'AR-STATUS-01'], 'register', 'SP1', [$in('08:00'), $out('12:00'), $in('14:11'), $out('18:00')], [
        'days' => [$d => ['live' => 1, 'status' => 'late', 'late' => 11, 'early' => 0, 'worked' => 469]],
    ]),

    // In and out only: the whole gap is taken, 600 - 120 = 480 (AR-SPLIT-02), whether they rested or worked (AR-SPLIT-09, AR-SPLIT-10); nothing is overtime.
    $case('GC-SPLIT-008', ['AR-SPLIT-02', 'AR-SPLIT-09', 'AR-SPLIT-10', 'AR-SPLIT-12'], 'register', 'SP1', [$in('08:00'), $out('18:00')], [
        'conflicts' => 0,
        'days' => [$d => ['live' => 1, 'status' => 'present', 'late' => 0, 'early' => 0, 'worked' => 480, 'breaks' => [], 'overtime' => []]],
    ]),

    // Left at the end of the first segment and no return: early 240 (AR-SPLIT-05). The record does not span the gap, so none of it is taken.
    $case('GC-SPLIT-009', ['AR-SPLIT-05', 'AR-SPLIT-02', 'AR-STATUS-03'], 'register', 'SP1', [$in('08:00'), $out('12:00')], [
        'days' => [$d => ['live' => 1, 'status' => 'early_leave', 'late' => 0, 'early' => 240, 'worked' => 240, 'check_out' => '12:00']],
    ]),
    // Left at 13:00, inside the gap: early 240; the gap is cut to the record, 12:00 to 13:00, so 300 - 60 = 240.
    $case('GC-SPLIT-010', ['AR-SPLIT-05', 'AR-SPLIT-02'], 'register', 'SP1', [$in('08:00'), $out('13:00')], [
        'days' => [$d => ['live' => 1, 'status' => 'early_leave', 'late' => 0, 'early' => 240, 'worked' => 240]],
    ]),
    // Left at 11:00, before the first segment's end: 60 + 240 = 300; worked 180.
    $case('GC-SPLIT-011', ['AR-SPLIT-05', 'AR-STATUS-03'], 'register', 'SP1', [$in('08:00'), $out('11:00')], [
        'days' => [$d => ['live' => 1, 'status' => 'early_leave', 'late' => 0, 'early' => 300, 'worked' => 180]],
    ]),
    // Left at 17:00 after a full return: early 60; 540 - 120 = 420.
    $case('GC-SPLIT-012', ['AR-SPLIT-05', 'AR-STATUS-03'], 'register', 'SP1', [$in('08:00'), $out('12:00'), $in('14:00'), $out('17:00')], [
        'days' => [$d => ['live' => 1, 'status' => 'early_leave', 'late' => 0, 'early' => 60, 'worked' => 420]],
    ]),

    // Afternoon only (AR-SPLIT-03, AR-SPLIT-11): in 14:20 is late 20, worked 220.
    $case('GC-SPLIT-013', ['AR-SPLIT-03', 'AR-SPLIT-11'], 'register', 'SP1', [$in('14:20'), $out('18:00')], [
        'days' => [$d => ['live' => 1, 'status' => 'late', 'late' => 20, 'early' => 0, 'worked' => 220, 'check_in' => '14:20']],
    ]),
    // In at 13:55 is rated against 14:00: present; the gap is cut to the record (13:55 to 14:00), 245 - 5 = 240.
    $case('GC-SPLIT-014', ['AR-SPLIT-03', 'AR-SPLIT-02', 'AR-SPLIT-11'], 'register', 'SP1', [$in('13:55'), $out('18:00')], [
        'days' => [$d => ['live' => 1, 'status' => 'present', 'late' => 0, 'early' => 0, 'worked' => 240]],
    ]),
    // A morning arrival is rated against the shift's start as always: 08:11 is late 11.
    $case('GC-SPLIT-015', ['AR-SPLIT-03', 'AR-STATUS-01', 'AR-MIN-01'], 'register', 'SP1', [$in('08:11'), $out('18:00')], [
        'days' => [$d => ['live' => 1, 'status' => 'late', 'late' => 11, 'early' => 0, 'worked' => 469]],
    ]),
    // In at 08:05 (within grace) and back at 14:30: late 30, not 35 (AR-SPLIT-13). 595 - 150 = 445.
    $case('GC-SPLIT-016', ['AR-SPLIT-13', 'AR-SPLIT-04'], 'register', 'SP1', [$in('08:05'), $out('12:00'), $in('14:30'), $out('18:00')], [
        'days' => [$d => ['live' => 1, 'status' => 'late', 'late' => 30, 'early' => 0, 'worked' => 445]],
    ]),

    // A rest day: nothing is late and nothing is early (AR-SPLIT-08); the whole span is rest day overtime (AR-OT-02), 08:20 to 17:00 is 520.
    $case('GC-SPLIT-017', ['AR-SPLIT-08', 'AR-MIN-06', 'AR-OT-02'], 'register', 'SP1', [$in('08:20'), $out('17:00')], [
        'days' => ['2026-10-17' => ['live' => 1, 'status' => 'present', 'late' => 0, 'early' => 0, 'overtime' => ['rest_day' => 520], 'class' => 'rest_day']],
    ], ['day' => '2026-10-17']),

    // A split night shift, 18:00 to 22:00 and 23:00 to 04:00: on time, 600 - 60 = 540, dated the day it began (AR-NIGHT-01).
    $case('GC-SPLIT-018', ['AR-SPLIT-02', 'AR-SHIFT-04', 'AR-NIGHT-01'], 'register', 'SP2', [$in('18:00'), $out('22:00'), $in('23:00'), $out('+1 04:00')], [
        'conflicts' => 0,
        'days' => [$d => ['live' => 1, 'status' => 'present', 'late' => 0, 'early' => 0, 'worked' => 540, 'check_in' => '18:00', 'check_out' => '04:00', 'overtime' => []]],
    ]),
    // The same night with the return at 23:30: late 30 from 23:00; the absence 22:00 to 23:30 is 90, so 600 - 90 = 510.
    $case('GC-SPLIT-019', ['AR-SPLIT-04', 'AR-SPLIT-02', 'AR-SHIFT-04'], 'register', 'SP2', [$in('18:00'), $out('22:00'), $in('23:30'), $out('+1 04:00')], [
        'days' => [$d => ['live' => 1, 'status' => 'late', 'late' => 30, 'early' => 0, 'worked' => 510]],
    ]),

    // The rejoin limit grows by the absence inside the gap (AR-SPLIT-07).
    // Out 08:30 and back 13:30 is 300 minutes, 90 inside the gap, limit 270: two records and a conflict.
    $case('GC-SPLIT-020', ['AR-SPLIT-07', 'AR-BREAK-02'], 'register', 'SP1', [$in('08:00'), $out('08:30'), $in('13:30')], [
        'conflicts' => 1,
        'days' => [$d => ['live' => 2]],
    ]),
    // 08:00 to 12:00 and 16:00 to 20:00, out 12:00 and back 16:00: 240 inside the gap, limit 420, one record; 720 - 240 = 480.
    $case('GC-SPLIT-021', ['AR-SPLIT-07', 'AR-SPLIT-02'], 'register', 'SP3', [$in('08:00'), $out('12:00'), $in('16:00'), $out('20:00')], [
        'conflicts' => 0,
        'days' => [$d => ['live' => 1, 'status' => 'present', 'late' => 0, 'early' => 0, 'worked' => 480, 'breaks' => ['out', 'in']]],
    ]),

    // A terminal that sends no direction: 08:00, 14:00, 18:00 closes the morning at 14:00 and the 18:00, at the shift's end, opens a second record and a conflict (AR-SPLIT-12).
    $case('GC-SPLIT-022', ['AR-SPLIT-12', 'AR-BREAK-02'], 'register', 'SP1', [$auto('08:00'), $auto('14:00'), $auto('18:00')], [
        'live' => 2,
        'conflicts' => 1,
        'days' => [$d => ['live' => 2]],
    ]),

    // A split time off the hour. SP4 is 08:00 to 12:30 and 14:00 to 18:00, a 90 minute gap: 600 - 90 = 510 (AR-SPLIT-02), nothing late or early.
    $case('GC-SPLIT-023', ['AR-SPLIT-02'], 'register', 'SP4', [$in('08:00'), $out('18:00')], [
        'conflicts' => 0,
        'days' => [$d => ['live' => 1, 'status' => 'present', 'late' => 0, 'early' => 0, 'worked' => 510, 'breaks' => [], 'overtime' => []]],
    ]),
    // Split times stored with seconds, as a MariaDB TIME column returns them: the same day as SP1, 600 - 120 = 480 (AR-SPLIT-02's own example).
    $case('GC-SPLIT-024', ['AR-SPLIT-02'], 'register', 'SP5', [$in('08:00'), $out('18:00')], [
        'conflicts' => 0,
        'days' => [$d => ['live' => 1, 'status' => 'present', 'late' => 0, 'early' => 0, 'worked' => 480, 'breaks' => [], 'overtime' => []]],
    ]),
    // Mutation survivors, overtime group (TRIAGE 2026-12-04, G2).
    // A record shorter than the break: 10 minutes less the break 30 is -20, never below zero (AR-MIN-04, AR-SPLIT-02): 0.
    $case('GC-SPLIT-025', ['AR-MIN-04', 'AR-SPLIT-02'], 'register', 'SP6', [$in('08:00'), $out('08:10')], [
        'days' => [$d => ['live' => 1, 'worked' => 0]],
    ]),
    // Back from an absence that began exactly when the gap ends (BASELINE 25dd, 25df, 25dg). Out 14:00 and back 14:30 on SP1: the absence begins at
    // split_in, so AR-SPLIT-04 says it is an ordinary break, not a return from the gap. Arrival 08:00 is on time, so present, late 0, early 0
    // (check-out 18:00 is the shift's end). Worked is 600 - 120 = 480: the absence only touches the gap, it shares no time with it, so it is
    // not in the union and stays covered by break_minutes, which is 0 on SP1 (AR-SPLIT-02, AR-MIN-04, ruled 2026-12-05).
    $case('GC-SPLIT-026', ['AR-SPLIT-04'], 'register', 'SP1', [$in('08:00'), $out('14:00'), $in('14:30'), $out('18:00')], [
        'conflicts' => 0,
        'days' => [$d => ['live' => 1, 'status' => 'present', 'late' => 0, 'early' => 0, 'worked' => 480, 'breaks' => ['out', 'in']]],
    ]),
    // The absence that ends exactly when the gap begins (ruled 2026-12-05, BASELINE 25dg). Out 11:30 and back 12:00 on SP1: the absence only touches
    // the gap, so it is not in the union (AR-SPLIT-02): 600 - 120 = 480, as AR-SPLIT-02's own example says. In 08:00 is on time, so present and late 0
    // (AR-SPLIT-03, AR-MIN-01); back at 12:00 is not after split_in_time, so no late return (AR-SPLIT-04); out 18:00 is the shift's end, early 0 (AR-SPLIT-05).
    $case('GC-SPLIT-027', ['AR-SPLIT-02', 'AR-MIN-04', 'AR-SPLIT-04'], 'register', 'SP1', [$in('08:00'), $out('11:30'), $in('12:00'), $out('18:00')], [
        'conflicts' => 0,
        'days' => [$d => ['live' => 1, 'status' => 'present', 'late' => 0, 'early' => 0, 'worked' => 480, 'breaks' => ['out', 'in']]],
    ]),
];
