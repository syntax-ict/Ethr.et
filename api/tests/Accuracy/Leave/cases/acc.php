<?php

declare(strict_types=1);

/*
 * Accrual (LVR-ACC-01 to LVR-ACC-11, LVR-YEAR-02, LVR-YEAR-04). DATA ONLY.
 *
 * The accrual job runs at 00:30 UTC on each `at`. `expect.after` has one
 * entry per act, in order: the balance row of the named leave-year number
 * after that act. Entitled values are tenths of a day. The default type is
 * 16 days, monthly accrual, no seniority step, and the default employee was
 * hired 2020-01-01, so every case that does not say otherwise isolates the
 * target arithmetic round(entitlement x months / 12, 1) from the step.
 */

$acc = fn (string $at): array => ['at' => $at.' 00:30', 'do' => 'accrue'];
$ent = fn (int $year, int $tenths): array => ['balance' => [$year => ['entitled_tenths' => $tenths]]];

$c = fn (string $id, array|string $rule, string $source, array $working, array $act, array $after, array $extra = []): array => [
    'id' => $id,
    'rule' => (array) $rule,
    'source' => $source,
    'working' => $working,
    'act' => $act,
    'expect' => ['after' => $after],
    ...$extra,
];

return [
    $c('GL-ACC-001', ['LVR-ACC-01', 'LVR-ACC-11'], 'register', [
        '16 days, no step, employed all of Gregorian 2026',
        '1 January, month 1: round(16 x 1 / 12, 1) = round(1.333, 1) = 1.3',
        '1 February, month 2: round(16 x 2 / 12, 1) = round(2.667, 1) = 2.7',
        '1 December, month 12: 16 x 12 / 12 = 16.0',
    ], [$acc('2026-01-01'), $acc('2026-02-01'), $acc('2026-12-01')], [$ent(2026, 13), $ent(2026, 27), $ent(2026, 160)]),

    $c('GL-ACC-002', ['LVR-ACC-01', 'LVR-ACC-02', 'LVR-ACC-11'], 'register', [
        'round(16 x m / 12, 1) for m = 1 to 12, each on the first day of the month',
        'm=1 1.333 -> 1.3; m=2 2.667 -> 2.7; m=3 4.000 -> 4.0; m=4 5.333 -> 5.3; m=5 6.667 -> 6.7; m=6 8.000 -> 8.0',
        'm=7 9.333 -> 9.3; m=8 10.667 -> 10.7; m=9 12.000 -> 12.0; m=10 13.333 -> 13.3; m=11 14.667 -> 14.7; m=12 16.0',
        'the target is rounded, not each month\'s share, so month 12 is exactly 16.0',
    ], array_map($acc, [
        '2026-01-01', '2026-02-01', '2026-03-01', '2026-04-01', '2026-05-01', '2026-06-01',
        '2026-07-01', '2026-08-01', '2026-09-01', '2026-10-01', '2026-11-01', '2026-12-01',
    ]), array_map(fn (int $t): array => $ent(2026, $t), [13, 27, 40, 53, 67, 80, 93, 107, 120, 133, 147, 160])),

    $c('GL-ACC-003', ['LVR-ACC-01', 'LVR-ACC-02', 'LVR-ACC-11'], 'register', [
        'a 20-day type: 1 January round(20 x 1 / 12, 1) = round(1.667, 1) = 1.7',
        '1 December: 20 x 12 / 12 = 20.0, not 12 x 1.7 = 20.4',
    ], [$acc('2026-01-01'), $acc('2026-12-01')], [$ent(2026, 17), $ent(2026, 200)], ['type' => ['default_days' => 20]]),

    $c('GL-ACC-004', ['LVR-ACC-01', 'LVR-ACC-11'], 'register', [
        'a 17-day type, 1 March (month 3): 17 x 3 / 12 = 4.25',
        'PHP round() is half away from zero on the exact quotient: 4.3 (not 4.2)',
    ], [$acc('2026-03-01')], [$ent(2026, 43)], ['type' => ['default_days' => 17]]),

    $c('GL-ACC-005', ['LVR-ACC-04', 'LVR-ACC-05'], 'register, waiting item 8', [
        'hired 2026-03-31, 16 days, read on 1 June 2026 (June credited in advance)',
        'reading A (the code): March counts whole, March to June = 4 months: 16 x 4 / 12 = 5.33 -> 5.3',
        'reading B: complete months only, 3: 4.0. Reading C: by days, 92 of 365: 4.03 -> 4.0',
    ], [$acc('2026-06-01')], [$ent(2026, 53)], [
        'employee' => ['hire_date' => '2026-03-31'],
        'signed' => null, 'waits_on' => '8',
        'readings' => ['A' => ['after' => [$ent(2026, 53)]], 'B' => ['after' => [$ent(2026, 40)]], 'C' => ['after' => [$ent(2026, 40)]]],
    ]),

    $c('GL-ACC-006', ['LVR-ACC-04', 'LVR-ACC-01'], 'register', [
        'hired on the first of the month, 2026-03-01: the whole of March is worked, so no part-month question',
        'read on 1 June 2026: March, April, May, June = 4 months: 16 x 4 / 12 = 5.33 -> 5.3',
    ], [$acc('2026-06-01')], [$ent(2026, 53)], ['employee' => ['hire_date' => '2026-03-01']]),

    $c('GL-ACC-007', ['LVR-ACC-04', 'LVR-ACC-05'], 'register, waiting item 8', [
        'hired 2026-01-01, left 2026-02-20, Gregorian year, read on 1 September 2026',
        'reading A (the code): January and February counted whole = 2 months: 16 x 2 / 12 = 2.67 -> 2.7, and still 2.7 in September',
        'reading B (complete months) would count January only; the register does not give its number',
    ], [$acc('2026-09-01')], [$ent(2026, 27)], [
        'employee' => ['hire_date' => '2026-01-01', 'termination_date' => '2026-02-20'],
        'signed' => null, 'waits_on' => '8',
    ]),

    $c('GL-ACC-008', ['LVR-ACC-04', 'LVR-ACC-05', 'LVR-YEAR-04'], 'register, waiting item 8', [
        'the same leaver on the Ethiopian year: 2026-01-01 is in Tahsas (month 4), 2026-02-20 in Yekatit (month 6) of year 2018',
        'reading A (the code): months 4, 5, 6 = 3 months: 16 x 3 / 12 = 4.0',
    ], [$acc('2026-09-01')], [$ent(2018, 40)], [
        'org' => ['leave_year' => 'ethiopian'],
        'employee' => ['hire_date' => '2026-01-01', 'termination_date' => '2026-02-20'],
        'signed' => null, 'waits_on' => '8',
    ]),

    $c('GL-ACC-009', ['LVR-YEAR-02', 'LVR-YEAR-04', 'LVR-ACC-01'], 'register', [
        'Ethiopian leave year, employed since 2020; year 2018 begins Meskerem 1 = 2025-09-11, Tikimt 1 = 2025-10-11, Pagume 1 = 2026-09-06',
        '2025-09-11 (month 1): 1.3, balance year 2018',
        '2025-10-11 (month 2): 2.7',
        '2026-09-06 (Pagume, part of month 12, no 13th month): 16.0; 2026-09-10 (Pagume 5): still 16.0',
        '2026-09-11 is Meskerem 1 of year 2019: a new balance row, month 1: 1.3; the 2018 row stays 16.0',
    ], [$acc('2025-09-11'), $acc('2025-10-11'), $acc('2026-09-06'), $acc('2026-09-10'), $acc('2026-09-11')], [
        $ent(2018, 13), $ent(2018, 27), $ent(2018, 160), $ent(2018, 160),
        ['balance' => [2019 => ['entitled_tenths' => 13], 2018 => ['entitled_tenths' => 160]]],
    ], ['org' => ['leave_year' => 'ethiopian']]),

    $c('GL-ACC-010', ['LVR-YEAR-04', 'LVR-ACC-01', 'LVR-ACC-04', 'LVR-ACC-05'], 'register, waiting item 8', [
        'hired 2026-09-06, the first day of Pagume, which is part of month 12 (Nehase plus Pagume): a part month',
        'reading A (the code): month 12 counts whole, 1 month: 16 x 1 / 12 = 1.3, balance year 2018',
        'on 2026-09-11 (Meskerem 1, year 2019) month 1: 1.3, balance year 2019',
    ], [$acc('2026-09-06'), $acc('2026-09-11')], [
        $ent(2018, 13),
        ['balance' => [2019 => ['entitled_tenths' => 13], 2018 => ['entitled_tenths' => 13]]],
    ], ['org' => ['leave_year' => 'ethiopian'], 'employee' => ['hire_date' => '2026-09-06'], 'signed' => null, 'waits_on' => '8']),

    $c('GL-ACC-024', ['LVR-YEAR-02', 'LVR-YEAR-04', 'LVR-ACC-01'], 'register', [
        'hired 2026-09-06 (Ethiopian year 2018), read on 2026-09-11, Meskerem 1 of year 2019',
        'hired in an earlier year than the one read: counted from month 1: 16 x 1 / 12 = 1.3, balance year 2019',
    ], [$acc('2026-09-11')], [$ent(2019, 13)], [
        'org' => ['leave_year' => 'ethiopian'], 'employee' => ['hire_date' => '2026-09-06'],
    ]),

    $c('GL-ACC-011', ['LVR-YEAR-04', 'LVR-ACC-04', 'LVR-ACC-05'], 'register, waiting item 8', [
        'hired 2026-09-07 (Pagume 2 of year 2018): counted as hired in month 12 of 2018 (register example)',
        'reading A (the code): 1 month = 1.3',
    ], [$acc('2026-09-08')], [$ent(2018, 13)], [
        'org' => ['leave_year' => 'ethiopian'], 'employee' => ['hire_date' => '2026-09-07'],
        'signed' => null, 'waits_on' => '8',
    ]),

    $c('GL-ACC-012', ['LVR-ACC-08'], 'register', [
        'annual accrual, 30 days: the whole yearly entitlement when the year\'s balance is first created',
        '2026-01-01: 30.0; never recomputed, so 2026-07-01 is still 30.0',
    ], [$acc('2026-01-01'), $acc('2026-07-01')], [$ent(2026, 300), $ent(2026, 300)], [
        'type' => ['default_days' => 30, 'accrual' => 'annual'],
    ]),

    $c('GL-ACC-013', ['LVR-ACC-08', 'LVR-ACC-05'], 'register, waiting item 8', [
        'a 30-day annual-accrual type, hired 2026-06-01: a joiner is not prorated, the full 30 for 2026',
        'reading A (the code): 30.0. Prorating readings (item 8) would give less',
    ], [$acc('2026-06-01')], [$ent(2026, 300)], [
        'type' => ['default_days' => 30, 'accrual' => 'annual'],
        'employee' => ['hire_date' => '2026-06-01'],
        'signed' => null, 'waits_on' => '8',
    ]),

    $c('GL-ACC-014', ['LVR-ACC-07', 'LVR-ENT-03'], 'register, items 1 and 7 (ruled 2026-12-01), reading A', [
        'hired 2024-03-15, Gregorian 2026, annual 16 with the step (every 2, extra 1), monthly accrual',
        'item 7 is ruled (2026-12-01): a step reached in the year counts for the whole year, for a monthly type too, so every run takes the entitlement at the year\'s last day, 2026-12-31',
        'item 1 reading A (offset 0, an existing type): 2 completed years at 2026-12-31 (the second anniversary is 2026-03-15), 16 + intdiv(2, 2) = 17',
        '1 February: 17 x 2 / 12 = 2.833 -> 2.8 (not 16 x 2 / 12 = 2.7, the figure before the ruling)',
        '1 March: 17 x 3 / 12 = 4.25 -> 4.3',
        '1 December: 17 x 12 / 12 = 17.0',
        'weighting each month by the rate in force (16.8) is not the rule; accrual never lowers a balance, so no one loses anything',
    ], [$acc('2026-02-01'), $acc('2026-03-01'), $acc('2026-12-01')], [$ent(2026, 28), $ent(2026, 43), $ent(2026, 170)], [
        'type' => ['default_days' => 16, 'seniority_every_years' => 2, 'seniority_extra_days' => 1],
        'employee' => ['hire_date' => '2024-03-15'],
    ]),

    $c('GL-ACC-015', ['LVR-ACC-08', 'LVR-ACC-07', 'LVR-ENT-03'], 'register, items 1 and 7 (ruled 2026-12-01), reading A', [
        'annual accrual 16 with the step (every 2, extra 1), offset 0, hired 2024-03-15, Gregorian 2026 and 2027',
        '2026-01-01: the entitlement is taken at the leave year\'s last day, 2026-12-31: 2 completed years (the second anniversary was 2026-03-15), 16 + 1 = 17.0',
        '2027-01-01: taken at 2027-12-31: 3 completed years, 16 + intdiv(3, 2) = 17.0',
    ], [$acc('2026-01-01'), $acc('2027-01-01')], [$ent(2026, 170), $ent(2027, 170)], [
        'type' => ['default_days' => 16, 'accrual' => 'annual', 'seniority_every_years' => 2, 'seniority_extra_days' => 1],
        'employee' => ['hire_date' => '2024-03-15'],
    ]),

    // Items 1 and 7 ruled 2026-12-01: the B variants (offset 1, the law) of the two cases above, and the cases the rulings add.
    $c('GL-ACC-030', ['LVR-ACC-07', 'LVR-ENT-03'], 'register, items 1 and 7 (ruled 2026-12-01), reading B', [
        'as GL-ACC-014 on reading B (offset 1): hired 2024-03-15, monthly accrual, 16 with the step',
        'every run takes the entitlement at the leave year\'s last day, 2026-12-31: 2 completed years (the second anniversary is 2026-03-15), 16 + intdiv(1, 2) = 16',
        '1 February: 16 x 2 / 12 = 2.67 -> 2.7',
        '1 March: 16 x 3 / 12 = 4.0',
        '1 December: 16 x 12 / 12 = 16.0 (the third anniversary is 2027-03-15, in the next year)',
    ], [$acc('2026-02-01'), $acc('2026-03-01'), $acc('2026-12-01')], [$ent(2026, 27), $ent(2026, 40), $ent(2026, 160)], [
        'type' => ['default_days' => 16, 'seniority_every_years' => 2, 'seniority_extra_days' => 1, 'seniority_first_step_after_years' => 1],
        'employee' => ['hire_date' => '2024-03-15'],
    ]),

    $c('GL-ACC-040', ['LVR-ACC-07', 'LVR-ACC-01', 'LVR-ENT-03'], 'register, item 7 (ruled 2026-12-01, monthly types too), reading B', [
        'hired 2023-02-10, monthly 16 with the step (every 2, extra 1), offset 1 (the law), Gregorian 2026',
        'the third anniversary is 2026-02-10, so 3 completed years at 2026-12-31: 16 + intdiv(2, 2) = 17 for the whole year',
        '1 January: 17 x 1 / 12 = 1.417 -> 1.4 (at 2026-01-31 it would be 2 years: 16 x 1 / 12 = 1.3)',
        '1 February: 17 x 2 / 12 = 2.833 -> 2.8 (16 x 2 / 12 = 2.7 before the ruling)',
        '1 December: 17.0',
    ], [$acc('2026-01-01'), $acc('2026-02-01'), $acc('2026-12-01')], [$ent(2026, 14), $ent(2026, 28), $ent(2026, 170)], [
        'type' => ['default_days' => 16, 'seniority_every_years' => 2, 'seniority_extra_days' => 1, 'seniority_first_step_after_years' => 1],
        'employee' => ['hire_date' => '2023-02-10'],
    ]),

    $c('GL-ACC-031', ['LVR-ACC-08', 'LVR-ACC-07', 'LVR-ENT-03'], 'register, items 1 and 7 (ruled 2026-12-01), reading B', [
        'as GL-ACC-015 on reading B (offset 1): annual accrual, hired 2024-03-15',
        '2026-01-01: taken at 2026-12-31: 2 completed years, 16 + intdiv(1, 2) = 16.0',
        '2027-01-01: taken at 2027-12-31: 3 completed years, 16 + intdiv(2, 2) = 17.0',
        'B for year y + 1 equals A for year y, so a type moved from A to B at the end of 2026 does not fall',
    ], [$acc('2026-01-01'), $acc('2027-01-01')], [$ent(2026, 160), $ent(2027, 170)], [
        'type' => ['default_days' => 16, 'accrual' => 'annual', 'seniority_every_years' => 2, 'seniority_extra_days' => 1, 'seniority_first_step_after_years' => 1],
        'employee' => ['hire_date' => '2024-03-15'],
    ]),

    $c('GL-ACC-032', ['LVR-ACC-06', 'LVR-ACC-07', 'LVR-ENT-03'], 'register, item 7 (ruled 2026-12-01), reading B', [
        'a leaver: hired 2023-09-15, left 2026-06-30, monthly accrual 16 with the step, offset 1 (the law)',
        'every run takes the entitlement at the earlier of the leave year\'s last day, 2026-12-31, and the termination date, 2026-06-30',
        '1 June run: months employed 6 (January to June); at 2026-06-30 2 completed years (the third anniversary is 2026-09-15): 16 + intdiv(1, 2) = 16; 16 x 6 / 12 = 8.0',
        '1 September run: months employed still 6 and the date is still 2026-06-30, so 8.0',
        'counted to 2026-12-31 it would be 3 years, 17 x 6 / 12 = 8.5, half a day earned after leaving',
    ], [$acc('2026-06-01'), $acc('2026-09-01')], [$ent(2026, 80), $ent(2026, 80)], [
        'type' => ['default_days' => 16, 'seniority_every_years' => 2, 'seniority_extra_days' => 1, 'seniority_first_step_after_years' => 1],
        'employee' => ['hire_date' => '2023-09-15', 'termination_date' => '2026-06-30'],
    ]),

    $c('GL-ACC-033', ['LVR-ACC-08', 'LVR-ACC-07', 'LVR-ENT-03'], 'register, item 7 (ruled 2026-12-01), reading A', [
        'a leaver on an annual-accrual type: hired 2022-09-15, left 2026-06-30, 16 with the step, offset 0',
        '2026-01-01: taken at the earlier of 2026-12-31 and the termination date 2026-06-30: 3 completed years (the fourth anniversary is 2026-09-15), 16 + intdiv(3, 2) = 17.0',
        'at 2026-12-31 it would be 4 years, 16 + intdiv(4, 2) = 18.0, a day earned after leaving',
    ], [$acc('2026-01-01')], [$ent(2026, 170)], [
        'type' => ['default_days' => 16, 'accrual' => 'annual', 'seniority_every_years' => 2, 'seniority_extra_days' => 1],
        'employee' => ['hire_date' => '2022-09-15', 'termination_date' => '2026-06-30'],
    ]),

    $c('GL-ACC-034', ['LVR-ACC-08', 'LVR-ACC-07', 'LVR-ENT-03'], 'register, item 7 (ruled 2026-12-01), reading B', [
        'a leaver on an annual-accrual type: hired 2023-09-15, left 2026-06-30, offset 1',
        'taken at the earlier of 2026-12-31 and 2026-06-30: 2 completed years, 16 + intdiv(1, 2) = 16.0',
        'at 2026-12-31 it would be 3 years: 17.0, a day earned after leaving',
    ], [$acc('2026-01-01')], [$ent(2026, 160)], [
        'type' => ['default_days' => 16, 'accrual' => 'annual', 'seniority_every_years' => 2, 'seniority_extra_days' => 1, 'seniority_first_step_after_years' => 1],
        'employee' => ['hire_date' => '2023-09-15', 'termination_date' => '2026-06-30'],
    ]),

    // Ethiopian leave years, annual accrual 16 with the step (every 2, extra 1). The entitlement is taken at the
    // year's last day. Year 2017 runs 11 Sep 2024 to 10 Sep 2025 (Pagume 6 to 10 Sep, five days); year 2019 runs
    // 11 Sep 2026 to 11 Sep 2027 (Pagume 6 to 11 Sep 2027, six days, so year 2020 begins on 12 Sep 2027).
    $c('GL-ACC-035', ['LVR-ACC-08', 'LVR-ACC-07', 'LVR-ENT-04', 'LVR-YEAR-02'], 'register, item 7 (ruled 2026-12-01), reading A', [
        'Ethiopian year 2017 (11 Sep 2024 to 10 Sep 2025), hired 2023-09-08 (Pagume 3 of year 2015), offset 0',
        'the second anniversary, 2025-09-08, falls on Pagume 3 of year 2017, three days before the year ends',
        'taken at 2025-09-10: 2 completed years, 16 + intdiv(2, 2) = 17.0 (taken at the year\'s first day, 2024-09-11, it would be 1 year: 16.0)',
    ], [$acc('2025-01-15')], [$ent(2017, 170)], [
        'org' => ['leave_year' => 'ethiopian'],
        'type' => ['default_days' => 16, 'accrual' => 'annual', 'seniority_every_years' => 2, 'seniority_extra_days' => 1],
        'employee' => ['hire_date' => '2023-09-08'],
    ]),

    $c('GL-ACC-036', ['LVR-ACC-08', 'LVR-ACC-07', 'LVR-ENT-04', 'LVR-YEAR-02'], 'register, items 1 and 7 (ruled 2026-12-01), reading B', [
        'as GL-ACC-035 on reading B (offset 1): hired 2023-09-08, Ethiopian year 2017',
        'taken at 2025-09-10: 2 completed years, 16 + intdiv(1, 2) = 16.0',
    ], [$acc('2025-01-15')], [$ent(2017, 160)], [
        'org' => ['leave_year' => 'ethiopian'],
        'type' => ['default_days' => 16, 'accrual' => 'annual', 'seniority_every_years' => 2, 'seniority_extra_days' => 1, 'seniority_first_step_after_years' => 1],
        'employee' => ['hire_date' => '2023-09-08'],
    ]),

    $c('GL-ACC-037', ['LVR-ACC-08', 'LVR-ACC-07', 'LVR-ENT-04', 'LVR-YEAR-02'], 'register, items 1 and 7 (ruled 2026-12-01), reading B', [
        'Ethiopian year 2019 (11 Sep 2026 to 11 Sep 2027), hired 2024-09-11 (1 Meskerem 2017), offset 1',
        'anniversaries: 2025-09-11 (1 year), 2026-09-11 (2 years, the first day of year 2019), 2027-09-11 (3 years, the last day of year 2019: Pagume 6)',
        'taken at 2027-09-11: 3 completed years, 16 + intdiv(2, 2) = 17.0 (it would be 16.0 if the year ended on 10 Sep, as 06 LB-010 says)',
    ], [$acc('2026-10-01')], [$ent(2019, 170)], [
        'org' => ['leave_year' => 'ethiopian'],
        'type' => ['default_days' => 16, 'accrual' => 'annual', 'seniority_every_years' => 2, 'seniority_extra_days' => 1, 'seniority_first_step_after_years' => 1],
        'employee' => ['hire_date' => '2024-09-11'],
    ]),

    $c('GL-ACC-038', ['LVR-ACC-08', 'LVR-ACC-07', 'LVR-ENT-04', 'LVR-YEAR-02'], 'register, items 1 and 7 (ruled 2026-12-01), reading B', [
        'Ethiopian year 2019, hired 2024-09-12, offset 1: the third anniversary, 2027-09-12, is the first day of year 2020',
        'taken at 2027-09-11: 2 completed years, 16 + intdiv(1, 2) = 16.0',
    ], [$acc('2026-10-01')], [$ent(2019, 160)], [
        'org' => ['leave_year' => 'ethiopian'],
        'type' => ['default_days' => 16, 'accrual' => 'annual', 'seniority_every_years' => 2, 'seniority_extra_days' => 1, 'seniority_first_step_after_years' => 1],
        'employee' => ['hire_date' => '2024-09-12'],
    ]),

    $c('GL-ACC-039', ['LVR-ACC-08', 'LVR-ACC-07', 'LVR-ENT-04', 'LVR-YEAR-02'], 'register, item 7 (ruled 2026-12-01), reading A', [
        'as GL-ACC-038 on reading A (offset 0): hired 2024-09-12, Ethiopian year 2019',
        'taken at 2027-09-11: 2 completed years (the second anniversary, 2026-09-12, is the second day of the year), 16 + intdiv(2, 2) = 17.0',
        'the year started on 2026-09-11 with 2 years not yet complete, so the old rule (taken at the first day) gave 16.0',
    ], [$acc('2026-10-01')], [$ent(2019, 170)], [
        'org' => ['leave_year' => 'ethiopian'],
        'type' => ['default_days' => 16, 'accrual' => 'annual', 'seniority_every_years' => 2, 'seniority_extra_days' => 1],
        'employee' => ['hire_date' => '2024-09-12'],
    ]),

    $c('GL-ACC-016', ['LVR-ACC-03', 'LVR-ACC-06'], 'register', [
        'accrued 8.0 on 1 June 2026 (month 6 of 16 days)',
        'a termination date of 2026-02-20 is then recorded: the target is lower, the balance does not fall',
        'the 1 September run leaves 8.0 (the target 2.7 is below it)',
    ], [$acc('2026-06-01'), ['do' => 'terminate', 'date' => '2026-02-20'], $acc('2026-09-01')], [
        $ent(2026, 80), null, $ent(2026, 80),
    ]),

    $c('GL-ACC-017', 'LVR-ACC-02', 'register', [
        'running accrual twice for the same moment changes nothing: 1 March, 16 x 3 / 12 = 4.0 both times',
    ], [$acc('2026-03-01'), $acc('2026-03-01')], [$ent(2026, 40), $ent(2026, 40)]),

    $c('GL-ACC-018', 'LVR-ACC-02', 'register', [
        'a missed day is caught up: the first run is on 15 June (month 6 of the year): 16 x 6 / 12 = 8.0',
    ], [$acc('2026-06-15')], [$ent(2026, 80)]),

    $c('GL-ACC-019', 'LVR-ACC-03', 'register', [
        'a balance already holds 10.0 entitled (seeded, not imported); the 1 January target is 1.3, the 1 July target 9.3',
        'accrual never lowers a balance: 10.0 both times (a manual figure above the target holds accrual still)',
    ], [$acc('2026-01-01'), $acc('2026-07-01')], [$ent(2026, 100), $ent(2026, 100)], [
        'balances' => [['year' => 2026, 'entitled_tenths' => 100, 'used_tenths' => 0, 'carried_tenths' => 0, 'pending_tenths' => 0]],
    ]),

    $c('GL-ACC-021', ['LVR-YEAR-02', 'LVR-ACC-01'], '06 LB-010', [
        'Ethiopian year, wizard\'s annual type (16, step every 2 extra 1), hired 2025-03-01 (before 2026-09-11, under 2 years)',
        'the entitlement is taken at the leave year\'s last day, 2027-09-11 (Pagume 6): hired 2025-03-01, the second anniversary 2027-03-01 falls in the year, so 2 completed years, offset 0: 16 + intdiv(2, 2) = 17',
        '2026-10-11 is Tikimt 1 of year 2019 (month 2): 17 x 2 / 12 = 2.833 -> 2.8, balance year 2019 (not 2026)',
        '2026-11-10 is Hidar 1 (month 3): 17 x 3 / 12 = 4.25 -> 4.3 (the Gregorian November would give 14.7)',
        'before the 2026-12-01 ruling the step was not yet reached at the month end: 2.7 and 4.0',
    ], [$acc('2026-10-11'), $acc('2026-11-10')], [$ent(2019, 28), $ent(2019, 43)], [
        'org' => ['leave_year' => 'ethiopian'],
        'type' => ['default_days' => 16, 'seniority_every_years' => 2, 'seniority_extra_days' => 1],
        'employee' => ['hire_date' => '2025-03-01'],
    ]),

    $c('GL-ACC-022', 'LVR-ACC-10', 'register, item 22 (ruled 2026-11-30, reading B)', [
        '16-day monthly type, hired 2020. 1 March: month 3, target 16 x 3 / 12 = 4.0',
        '10.0 imported in March is above the target: entitled 4.0, the 6.0 above it kept as the person own days; remaining 10.0',
        '1 April: target round(16 x 4 / 12, 1) = 5.3: entitled 5.3, excess 6.0, remaining 11.3',
        '1 August: target round(16 x 8 / 12, 1) = 10.7: entitled 10.7, excess 6.0, remaining 16.7',
    ], [
        $acc('2026-03-01'),
        ['at' => '2026-03-01 06:00', 'do' => 'import', 'year' => 2026, 'entitled_tenths' => 100],
        $acc('2026-04-01'),
        $acc('2026-08-01'),
    ], [
        ['balance' => [2026 => ['entitled_tenths' => 40]]],
        ['balance' => [2026 => ['entitled_tenths' => 40, 'excess_tenths' => 60, 'remaining_tenths' => 100]]],
        ['balance' => [2026 => ['entitled_tenths' => 53, 'excess_tenths' => 60, 'remaining_tenths' => 113]]],
        ['balance' => [2026 => ['entitled_tenths' => 107, 'excess_tenths' => 60, 'remaining_tenths' => 167]]],
    ]),

    $c('GL-ACC-025', ['LVR-ACC-10', 'LVR-YEAR-02', 'LVR-YEAR-04'], 'register, item 22', [
        'Ethiopian leave year, 16-day monthly type, employed since 2020; 2026-09-08 is Pagume 3 of year 2018, still month 12',
        'target 16 x 12 / 12 = 16.0; 20.0 imported for 2018: entitled 16.0, excess 4.0, remaining 20.0',
    ], [
        ['at' => '2026-09-08 06:00', 'do' => 'import', 'year' => 2018, 'entitled_tenths' => 200],
    ], [
        ['balance' => [2018 => ['entitled_tenths' => 160, 'excess_tenths' => 40, 'remaining_tenths' => 200]]],
    ], ['org' => ['leave_year' => 'ethiopian']]),

    $c('GL-ACC-023', 'LVR-ACC-09', 'register', [
        'a one-time type (marriage, 3 days) refills every leave year exactly as an annual type',
        '2026-01-01: 3.0; 2027-01-01: 3.0 again (AZ E-07 expects one entitlement per occurrence)',
    ], [$acc('2026-01-01'), $acc('2027-01-01')], [$ent(2026, 30), $ent(2027, 30)], [
        'undecided' => true,
        'type' => ['code' => 'marriage', 'default_days' => 3, 'accrual' => 'one_time'],
    ]),
];
