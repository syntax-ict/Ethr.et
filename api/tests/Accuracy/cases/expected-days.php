<?php

declare(strict_types=1);

/*
 * What a day is for a person who has no record, read as the timesheet ledger
 * reads it. S1, Tuesday 2026-10-13, read the next morning at 10:00 unless a
 * case says otherwise. A second person's record that day makes the
 * organisation one that records attendance (AR-ABS-05, AR-ABS-10); the first
 * such record also starts attendance (AR-ABS-11). DATA ONLY.
 */

$d = '2026-10-13';

$case = fn (string $id, array|string $rule, string $source, array $day, array $extra = [], string $date = '2026-10-13'): array => [
    'id' => $id,
    'rule' => (array) $rule,
    'source' => $source,
    'shift' => 'S1',
    'punches' => [],
    'now' => '+1 10:00',
    'setup' => ['peer' => true],
    'expect' => ['live' => 0, 'days' => [$date => $day]],
    ...$extra,
];

return [
    $case('GC-ABS-001', ['AR-ABS-04', 'AR-ABS-01'], '05 ABS-001', ['class' => 'workday', 'code' => 'A']),
    $case('GC-ABS-002', ['AR-ABS-01', 'AR-ABS-03'], '05 ABS-001', ['class' => 'holiday', 'code' => 'H'], ['setup' => ['peer' => true, 'holiday' => true]]),
    $case('GC-ABS-003', ['AR-ABS-01', 'AR-ABS-02'], '05 ABS-001', ['class' => 'rest_day', 'code' => 'R'], ['day' => '2026-10-17', 'setup' => ['peer' => '2026-10-17']], '2026-10-17'),
    $case('GC-ABS-004', ['AR-ABS-01'], '05 ABS-001', ['class' => 'on_leave', 'code' => 'AL'], ['setup' => ['peer' => true, 'leave' => ['2026-10-13', '2026-10-13']]]),
    $case('GC-ABS-005', ['AR-ABS-01'], 'register', ['class' => 'not_employed', 'code' => "\u{2013}"], ['setup' => ['peer' => true, 'hire_date' => '2026-10-14']]),
    $case('GC-ABS-006', ['AR-ABS-04'], 'register', ['class' => 'workday', 'code' => null], ['now' => '10:00']),
    $case('GC-ABS-007', ['AR-ABS-03', 'AR-ABS-04'], '05 HOL-003', ['class' => 'workday', 'code' => 'A'], ['setup' => ['peer' => true, 'holiday_elsewhere' => true]]),
    $case('GC-ABS-008', ['AR-ABS-05'], 'register', ['class' => 'workday', 'code' => null], ['setup' => []]),
    // AR-ABS-10: the only other record is dated after the days read, so it never counts and nothing was recorded.
    $case('GC-ABS-009', ['AR-ABS-05', 'AR-ABS-10'], 'register', ['class' => 'workday', 'code' => null], ['now' => '+3 10:00', 'setup' => ['peer' => '2026-10-15']]),
    // AR-ABS-10: the only record of the organisation is a peer's voided one, with punches. Nothing was recorded.
    $case('GC-ABS-010', ['AR-ABS-10', 'AR-ABS-04'], 'register', ['class' => 'workday', 'code' => null], ['setup' => ['peer_voided' => true]]),
    // AR-ABS-11: attendance starts with the organisation's first record, 15 October. No workday before it is absent; the day itself is.
    $case('GC-ABS-011', ['AR-ABS-11', 'AR-ABS-10'], 'register', ['class' => 'workday', 'code' => null], [
        'day' => '2026-10-15', 'now' => '+1 10:00', 'setup' => ['peer' => '2026-10-15'],
        'expect' => ['live' => 0, 'days' => [
            '2026-10-01' => ['class' => 'workday', 'code' => null],
            '2026-10-14' => ['class' => 'workday', 'code' => null],
            '2026-10-15' => ['class' => 'workday', 'code' => 'A'],
        ]],
    ]),
    // AR-ABS-11: HR's date, 12 October, wins over the first record (a test punch on 5 October); 13 October is absent.
    $case('GC-ABS-012', ['AR-ABS-11'], 'register', ['class' => 'workday', 'code' => null], [
        'day' => '2026-10-14', 'now' => '10:00', 'setup' => ['peer' => ['2026-10-05', '2026-10-13'], 'attendance_start' => '2026-10-12'],
        'expect' => ['live' => 0, 'days' => [
            '2026-10-05' => ['class' => 'workday', 'code' => null],
            '2026-10-06' => ['class' => 'workday', 'code' => null],
            '2026-10-13' => ['class' => 'workday', 'code' => 'A'],
        ]],
    ]),
    // AR-ABS-10: HR's date is 1 October and the only record is dated 14 October, the day read. Today does not count until it is over.
    $case('GC-ABS-013', ['AR-ABS-10'], 'register', ['class' => 'workday', 'code' => null], [
        'day' => '2026-10-14', 'now' => '10:00', 'setup' => ['peer' => '2026-10-14', 'attendance_start' => '2026-10-01'],
        'expect' => ['live' => 0, 'days' => [
            '2026-10-13' => ['class' => 'workday', 'code' => null],
            '2026-10-14' => ['class' => 'workday', 'code' => null],
        ]],
    ]),
];
