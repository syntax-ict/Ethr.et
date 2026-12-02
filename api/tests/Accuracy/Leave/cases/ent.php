<?php

declare(strict_types=1);

/*
 * Yearly entitlement (LVR-ENT-01, LVR-ENT-03, LVR-ENT-04, LVR-ENT-08). DATA ONLY.
 *
 * LVR-ENT-03 was ruled on 2026-12-01 (owner, through the development session, after an
 * independent review; no counsel has signed): the law is Reading B, and the reading is stored
 * per leave type in `seniority_first_step_after_years` (0 is Reading A, 1 is Reading B). So each
 * seniority case is typed twice, by hand, from the table of item 1 of the register:
 *
 *   completed years   1    2    3    4    5
 *   Reading A        16   17   17   18   18     (offset 0, every type that existed on 2026-12-01)
 *   Reading B        16   16   17   17   18     (offset 1, the law, every type made after it)
 *
 * GL-ENT-001 to 013 are the A variants (the default offset is 0). GL-ENT-014 to 023 are the B
 * variants of 001 to 010, and GL-ENT-024 to 027 a 29 February hire under both readings. The
 * floor of LVR-ENT-06 is a validation, not an entitlement: its hand-typed table is in
 * tests/Feature/Leave/LeaveSeniorityFloorTest.php.
 *
 * A case that cites LVR-ENT-01 has its value in LVR-ENT-02 (Undecided, legal, item 2) and so waits on it
 * (the register guard requires it). The cases whose subject is only the reading (LVR-ENT-03) cite that
 * rule alone and are asserted. Built on the type's OWN values (default
 * 16, one more day for every 2 completed years), never on the statutory ones, so a case
 * isolates the arithmetic from LVR-ENT-02.
 */

$step = ['default_days' => 16, 'seniority_every_years' => 2, 'seniority_extra_days' => 1];
$readingB = ['seniority_first_step_after_years' => 1];

$e = fn (string $id, array|string $rule, string $source, ?string $hire, string $asOf, array $working, int $tenths, array $extra = [], array $type = []): array => [
    'id' => $id,
    'rule' => (array) $rule,
    'source' => $source,
    'working' => $working,
    'as_of' => $asOf,
    'employee' => ['hire_date' => $hire],
    'type' => [...$step, ...$type],
    'expect' => ['entitlement_tenths' => $tenths],
    ...$extra,
];

return [
    // The A variants: offset 0, the more generous reading every existing type keeps.
    $e('GL-ENT-001', ['LVR-ENT-01', 'LVR-ENT-03'], 'register', '2025-06-01', '2026-12-31', [
        'hired 2025-06-01, taken 2026-12-31: 1 completed year',
        'readings A and B agree at 1 year (table, item 1): 16',
        '16 days = 160 tenths',
    ], 160, ['signed' => null, 'waits_on' => '2']),
    $e('GL-ENT-002', ['LVR-ENT-01', 'LVR-ENT-03'], 'register', '2023-06-01', '2026-12-31', [
        'hired 2023-06-01, taken 2026-12-31: 3 completed years',
        'readings A and B agree at 3 years (table, item 1): 17',
        '17 days = 170 tenths',
    ], 170, ['signed' => null, 'waits_on' => '2']),
    $e('GL-ENT-003', ['LVR-ENT-01', 'LVR-ENT-03'], 'register', '2021-06-01', '2026-12-31', [
        'hired 2021-06-01, taken 2026-12-31: 5 completed years',
        'readings A and B agree at 5 years (table, item 1): 18',
        '18 days = 180 tenths',
    ], 180, ['signed' => null, 'waits_on' => '2']),
    $e('GL-ENT-004', 'LVR-ENT-03', 'register, item 1 (ruled 2026-12-01), reading A', '2024-06-01', '2026-12-31', [
        'hired 2024-06-01, taken 2026-12-31: 2 completed years',
        'reading A (offset 0, an existing type): 16 + 1 = 17 = 170 tenths',
    ], 170),
    $e('GL-ENT-005', 'LVR-ENT-03', 'register (item 1 example), 06 LB-002, reading A', '2022-06-01', '2026-12-31', [
        'hired 2022-06-01, taken 2026-12-31: 4 completed years',
        'reading A (offset 0, an existing type, and 06 LB-002): 16 + 2 x 1 = 18 = 180 tenths',
    ], 180),
    // LVR-ENT-04: the anniversary day itself completes the year.
    $e('GL-ENT-006', 'LVR-ENT-04', 'register', '2024-06-01', '2026-05-31', [
        'hired 2024-06-01, taken 2026-05-31: the day before the second anniversary, 1 completed year',
        '1 year: 16 under both readings = 160 tenths',
    ], 160),
    $e('GL-ENT-007', ['LVR-ENT-04', 'LVR-ENT-03'], 'register, item 1 (ruled 2026-12-01), reading A', '2024-06-01', '2026-06-01', [
        'hired 2024-06-01, taken 2026-06-01: the anniversary itself completes year 2',
        '2 completed years, reading A: 17 = 170 tenths',
    ], 170),
    $e('GL-ENT-008', 'LVR-ENT-04', 'register', '2024-02-29', '2026-02-28', [
        'hired 2024-02-29 (a leap day), taken 2026-02-28: 1 completed year (2 on 2026-03-01)',
        '1 year: 16 = 160 tenths',
    ], 160),
    $e('GL-ENT-009', ['LVR-ENT-04', 'LVR-ENT-03'], 'register, item 1 (ruled 2026-12-01), reading A', '2024-02-29', '2026-03-01', [
        'hired 2024-02-29, taken 2026-03-01: 2 completed years',
        'reading A: 17 = 170 tenths',
    ], 170),
    $e('GL-ENT-010', ['LVR-ENT-04', 'LVR-ENT-03'], 'register, item 1 (ruled 2026-12-01), reading A', '2024-02-29', '2028-02-29', [
        'hired 2024-02-29, taken 2028-02-29: 4 completed years',
        'reading A: 18 = 180 tenths',
    ], 180),
    $e('GL-ENT-011', 'LVR-ENT-08', 'register', null, '2026-12-31', [
        'no hire date: no seniority step, whatever the date',
        '16 days = 160 tenths',
    ], 160),
    $e('GL-ENT-012', 'LVR-ENT-01', 'register', '2016-01-01', '2026-12-31', [
        'both step fields must be above zero; with the step cleared (every 0, extra 0) the entitlement is the type\'s default',
        '10 completed years, no step: 16 = 160 tenths',
    ], 160, ['signed' => null, 'waits_on' => '2'], ['seniority_every_years' => 0, 'seniority_extra_days' => 0]),
    $e('GL-ENT-013', 'LVR-ENT-01', 'register', '2026-12-31', '2026-12-31', [
        'the step needs a hire date BEFORE the date taken: hired the same day, 0 completed years',
        '16 = 160 tenths',
    ], 160, ['signed' => null, 'waits_on' => '2']),

    // The B variants of 001 to 010: offset 1, the law (Art. 77(1)): default + intdiv(max(0, y - 1), 2).
    $e('GL-ENT-014', ['LVR-ENT-01', 'LVR-ENT-03'], 'register, item 1 (ruled 2026-12-01), reading B', '2025-06-01', '2026-12-31', [
        'as GL-ENT-001 on reading B (offset 1): 1 completed year, 16 + intdiv(0, 2) = 16 = 160 tenths',
    ], 160, ['signed' => null, 'waits_on' => '2'], $readingB),
    $e('GL-ENT-015', ['LVR-ENT-01', 'LVR-ENT-03'], 'register, item 1 (ruled 2026-12-01), reading B', '2023-06-01', '2026-12-31', [
        'as GL-ENT-002 on reading B: 3 completed years, 16 + intdiv(2, 2) = 17 = 170 tenths',
    ], 170, ['signed' => null, 'waits_on' => '2'], $readingB),
    $e('GL-ENT-016', ['LVR-ENT-01', 'LVR-ENT-03'], 'register, item 1 (ruled 2026-12-01), reading B', '2021-06-01', '2026-12-31', [
        'as GL-ENT-003 on reading B: 5 completed years, 16 + intdiv(4, 2) = 18 = 180 tenths',
    ], 180, ['signed' => null, 'waits_on' => '2'], $readingB),
    $e('GL-ENT-017', 'LVR-ENT-03', 'register, item 1 (ruled 2026-12-01), reading B', '2024-06-01', '2026-12-31', [
        'as GL-ENT-004 on reading B: 2 completed years, 16 + intdiv(1, 2) = 16 = 160 tenths',
    ], 160, [], $readingB),
    $e('GL-ENT-018', 'LVR-ENT-03', 'register (item 1 example), reading B', '2022-06-01', '2026-12-31', [
        'as GL-ENT-005 on reading B: 4 completed years, 16 + intdiv(3, 2) = 17 = 170 tenths',
        'a new type: 06 LB-002 reads 17 where an existing one reads 18',
    ], 170, [], $readingB),
    $e('GL-ENT-019', 'LVR-ENT-04', 'register', '2024-06-01', '2026-05-31', [
        'as GL-ENT-006 on reading B: 1 completed year, 16 = 160 tenths',
    ], 160, [], $readingB),
    $e('GL-ENT-020', ['LVR-ENT-04', 'LVR-ENT-03'], 'register, item 1 (ruled 2026-12-01), reading B', '2024-06-01', '2026-06-01', [
        'as GL-ENT-007 on reading B: the anniversary completes year 2, 16 + intdiv(1, 2) = 16 = 160 tenths',
    ], 160, [], $readingB),
    $e('GL-ENT-021', 'LVR-ENT-04', 'register', '2024-02-29', '2026-02-28', [
        'as GL-ENT-008 on reading B: 1 completed year, 16 = 160 tenths',
    ], 160, [], $readingB),
    $e('GL-ENT-022', ['LVR-ENT-04', 'LVR-ENT-03'], 'register, item 1 (ruled 2026-12-01), reading B', '2024-02-29', '2026-03-01', [
        'as GL-ENT-009 on reading B: 2 completed years, 16 = 160 tenths',
    ], 160, [], $readingB),
    $e('GL-ENT-023', ['LVR-ENT-04', 'LVR-ENT-03'], 'register, item 1 (ruled 2026-12-01), reading B', '2024-02-29', '2028-02-29', [
        'as GL-ENT-010 on reading B: 4 completed years, 16 + intdiv(3, 2) = 17 = 170 tenths',
    ], 170, [], $readingB),

    // A hire on 29 February, the years completing on 1 March in a common year (LVR-ENT-04), under both readings.
    $e('GL-ENT-024', ['LVR-ENT-04', 'LVR-ENT-03'], 'register, item 1 (ruled 2026-12-01), reading B', '2024-02-29', '2027-02-28', [
        'hired 2024-02-29, taken 2027-02-28: the third anniversary falls on 2027-03-01 in a common year, so 2 completed years',
        'reading B: 16 + intdiv(1, 2) = 16 = 160 tenths',
    ], 160, [], $readingB),
    $e('GL-ENT-025', ['LVR-ENT-04', 'LVR-ENT-03'], 'register, item 1 (ruled 2026-12-01), reading B', '2024-02-29', '2027-03-01', [
        'hired 2024-02-29, taken 2027-03-01: 3 completed years',
        'reading B: 16 + intdiv(2, 2) = 17 = 170 tenths',
    ], 170, [], $readingB),
    $e('GL-ENT-026', ['LVR-ENT-04', 'LVR-ENT-03'], 'register, item 1 (ruled 2026-12-01), reading A', '2024-02-29', '2027-02-28', [
        'hired 2024-02-29, taken 2027-02-28: 2 completed years',
        'reading A: 16 + intdiv(2, 2) = 17 = 170 tenths (the day before, B gives 16)',
    ], 170),
    $e('GL-ENT-027', ['LVR-ENT-04', 'LVR-ENT-03'], 'register, item 1 (ruled 2026-12-01), reading A', '2024-02-29', '2027-03-01', [
        'hired 2024-02-29, taken 2027-03-01: 3 completed years',
        'reading A: 16 + intdiv(3, 2) = 17 = 170 tenths',
    ], 170),
];
