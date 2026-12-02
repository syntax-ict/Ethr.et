<?php

declare(strict_types=1);

/*
 * Art. 85 sick leave (LVR-SICK-01 to LVR-SICK-14). DATA ONLY.
 *
 * LVR-SICK-07 (what a month is, and the tiers) and LVR-SICK-11 (sick leave in probation) were
 * ruled on 2026-12-01 by the owner, through the development session; no counsel or accountant
 * has signed. So a case that cites only them is asserted, and has no `waits_on`. The cases that
 * also depend on the fixed-or-rolling window (LVR-SICK-05, item 3) still wait for that item.
 * Typed from the register's reading A; `readings` holds reading B where the register works it.
 *
 * A month is M = max(working days per month, ceil(13 x S / 12)), S the days the person is
 * scheduled in the 28 days from the period's first day (28 for a type counted in calendar days),
 * for a period whose first day is on or after 2027-01-01. The cases from GL-SICK-006 on are on
 * or after that date unless they pin the earlier one. March 2027 starts on a Monday (checked
 * with `date`), so day n of a run of charged days from Mon 2027-03-01 on Monday to Saturday is
 * Mon 2027-03-01 + 7 x intdiv(n-1, 6) + (n-1) mod 6 days; on Monday to Friday, 7 x intdiv(n-1, 5)
 * + (n-1) mod 5. No case has a holiday.
 *
 * Dates are worked by hand on Monday to Friday with no holiday. The n-th
 * charged day of a run that starts on a Monday is that Monday + 7 x intdiv(n-1, 5)
 * + (n-1) mod 5 days.
 */

$sick = ['code' => 'sick', 'default_days' => 30, 'follows_art85' => true];
$ap = fn (string $key, string $from, string $to, int $days): array => ['key' => $key, 'from' => $from, 'to' => $to, 'days' => $days, 'status' => 'approved'];

$c = fn (string $id, array|string $rule, string $source, ?string $waiting, array $working, array $requests, array $expect, array $extra = []): array => [
    'id' => $id,
    'rule' => (array) $rule,
    'source' => $source,
    'working' => $working,
    'type' => $sick,
    'requests' => $requests,
    'expect' => $expect,
    ...($waiting === null ? [] : ['signed' => null, 'waits_on' => $waiting]),
    ...$extra,
];

return [
    $c('GL-SICK-001', ['LVR-SICK-01', 'LVR-SICK-06', 'LVR-SICK-02'], 'register', null, [
        'one run of 133 charged days from Mon 2026-04-06, no holiday, M = 22',
        'day 1 = 6 April; day n = 6 April + 7 x intdiv(n-1, 5) + (n-1) mod 5 days',
        'day 22: +28 +1 = 5 May, full. Day 23: 6 May, half',
        'day 66: +91 = 6 July, half. Day 67: 7 July, unpaid',
        'day 132: +182 +1 = 6 October, unpaid. Day 133: 7 October, beyond',
        'tiers: days 1-22 full, 23-66 half, 67-132 unpaid, 133 beyond',
    ], [$ap('R1', '2026-04-06', '2026-10-07', 133)], ['tiers' => [['m' => 22, 'dates' => [
        '2026-04-06' => 'full', '2026-05-05' => 'full', '2026-05-06' => 'half', '2026-07-06' => 'half',
        '2026-07-07' => 'unpaid', '2026-10-06' => 'unpaid', '2026-10-07' => 'beyond',
    ]]]]),

    $c('GL-SICK-002', ['LVR-SICK-04', 'LVR-SICK-05'], 'register', '3', [
        '22 sick days 1 to 30 April 2026 (Wed 1 April to Thu 30 April: 3 + 5 + 5 + 5 + 4 = 22), first day 2026-04-01',
        'the period ends 2026-04-01 + 12 months - 1 day = 2027-03-31, that day inside',
        'Wed 2027-03-31 is the 23rd day of the period: half pay',
        'Thu 2027-04-01 starts a new period: full pay',
        'reading B (rolling twelve months back): 2 April 2026 to 1 April 2027 holds 21 April days + 31 March = 22, so 1 April 2027 is day 23: half',
    ], [$ap('R1', '2026-04-01', '2026-04-30', 22), $ap('R2', '2027-03-31', '2027-03-31', 1), $ap('R3', '2027-04-01', '2027-04-01', 1)], [
        'tiers' => [['m' => 22, 'dates' => ['2026-04-30' => 'full', '2027-03-31' => 'half', '2027-04-01' => 'full']]],
    ], ['readings' => ['B' => ['tiers' => [['m' => 22, 'dates' => ['2026-04-30' => 'full', '2027-03-31' => 'half', '2027-04-01' => 'half']]]]]]),

    $c('GL-SICK-003', ['LVR-SICK-04', 'LVR-SICK-05'], 'register (item 3 example)', '3', [
        '22 days 1 to 30 April 2026; 22 days Mon 1 to Tue 30 March 2027 (20 + 2); then 5 days Mon 2027-04-05 to Fri 2027-04-09',
        'reading A (the code): the first period ran 2026-04-01 to 2027-03-31; March days are days 23 to 44: half',
        'the April 2027 days open a new period: full pay',
        'reading B: 12 months back from 2027-04-05 hold 19 + 22 = 41 days, so the April 2027 days are days 42 to 46: half',
    ], [$ap('R1', '2026-04-01', '2026-04-30', 22), $ap('R2', '2027-03-01', '2027-03-30', 22), $ap('R3', '2027-04-05', '2027-04-09', 5)], [
        'tiers' => [['m' => 22, 'dates' => ['2027-03-01' => 'half', '2027-03-30' => 'half', '2027-04-05' => 'full', '2027-04-09' => 'full']]],
    ], ['readings' => ['B' => ['tiers' => [['m' => 22, 'dates' => ['2027-03-01' => 'half', '2027-03-30' => 'half', '2027-04-05' => 'half', '2027-04-09' => 'half']]]]]]),

    $c('GL-SICK-004', 'LVR-SICK-04', 'register', null, [
        'first day 2028-02-29, 22 charged days to Wed 2028-03-29 (1 + 3 + 5 + 5 + 5 + 3)',
        'the period ends 2028-02-29 + 12 months - 1 day = 2029-02-28 (run on 2026-11-28 per the register)',
        'Wed 2029-02-28 is day 23: half. Thu 2029-03-01 opens a new period: full',
    ], [$ap('R1', '2028-02-29', '2028-03-29', 22), $ap('R2', '2029-02-28', '2029-02-28', 1), $ap('R3', '2029-03-01', '2029-03-01', 1)], [
        'tiers' => [['m' => 22, 'dates' => ['2028-03-29' => 'full', '2029-02-28' => 'half', '2029-03-01' => 'full']]],
    ]),

    $c('GL-SICK-005', 'LVR-SICK-09', 'register', null, [
        'a first period with 110 approved charged days (Mon 2026-04-06 to Fri 2026-09-04)',
        'a further 30-day request (Mon 2026-09-07 to Fri 2026-10-16) is days 111 to 140: beyond 132, refused',
        'a 20-day request (Mon 2026-09-07 to Fri 2026-10-02) is days 111 to 130: accepted, stored 20',
    ], [$ap('R1', '2026-04-06', '2026-09-04', 110)], [
        'after' => [['refused' => true], ['refused' => false, 'requests' => ['R3' => ['days' => 20]]]],
    ], [
        'now' => '2026-09-01 09:00',
        'act' => [
            ['do' => 'file', 'key' => 'R2', 'from' => '2026-09-07', 'to' => '2026-10-16', 'by' => 'hr'],
            ['do' => 'file', 'key' => 'R3', 'from' => '2026-09-07', 'to' => '2026-10-02', 'by' => 'hr'],
        ],
    ]),

    $c('GL-SICK-006', ['LVR-SICK-13', 'LVR-SICK-03'], 'register, rewritten 2026-12-01 (LVR-SICK-13 is superseded: a month is stored per period)', null, [
        '30 charged days Mon 2026-04-06 to Fri 2026-05-15, filed and approved on 2026-04-01 (the first day is before 2027-01-01: M = the working days per month, 22)',
        'M = 22: days 1-22 full (day 22 = 5 May), day 23 = 6 May half',
        'approval stores M = 22 with the period. The organisation then sets 24: the stored M of the open period is still 22',
        'day 23 (6 May) is still half, and so are day 25 (8 May) and day 30 (15 May); under 24 they would be full until 7 May',
    ], [], [
        'after' => [['refused' => false], ['refused' => false], []],
        'tiers' => [['m' => 22, 'dates' => ['2026-05-05' => 'full', '2026-05-06' => 'half', '2026-05-08' => 'half', '2026-05-15' => 'half']]],
    ], [
        'now' => '2026-04-01 09:00',
        'act' => [
            ['do' => 'file', 'key' => 'R1', 'from' => '2026-04-06', 'to' => '2026-05-15', 'by' => 'hr'],
            ['do' => 'approve', 'key' => 'R1', 'by' => 'hr2'],
            ['do' => 'set_working_days', 'value' => 24],
        ],
    ]),

    $c('GL-SICK-007', ['LVR-SICK-07', 'LVR-SICK-06', 'LVR-SICK-09'], 'register (ruled by the owner through the development session on 2026-12-01; no counsel or accountant has signed)', null, [
        'six-day shift (Monday to Saturday), no holiday; one run of 157 charged days from Mon 2027-03-01',
        'S = 4 weeks x 6 = 24 scheduled days in the 28 days from 1 March; M = max(22, ceil(13 x 24 / 12) = 26) = 26',
        'day n = 1 March + 7 x intdiv(n-1, 6) + (n-1) mod 6 days',
        'day 22: +21 +3 = Thu 25 March, full. Day 23: Fri 26 March, full (it is half at M = 22). Day 26: +28 +1 = Tue 30 March, full. Day 27: Wed 31 March, half',
        'days allowed 6 x 26 = 156; half pay to day 3 x 26 = 78: 7 x 12 + 5 = +89 = Sat 29 May half; day 79: 7 x 13 = +91 = Mon 31 May unpaid',
        'day 156: 7 x 25 + 5 = +180 = Sat 28 August, unpaid; day 157: 7 x 26 = +182 = Mon 30 August, beyond',
    ], [$ap('R1', '2027-03-01', '2027-08-30', 157)], ['tiers' => [['m' => 26, 'dates' => [
        '2027-03-25' => 'full', '2027-03-26' => 'full', '2027-03-30' => 'full', '2027-03-31' => 'half',
        '2027-05-29' => 'half', '2027-05-31' => 'unpaid', '2027-08-28' => 'unpaid', '2027-08-30' => 'beyond',
    ]]]], ['employee' => ['shift' => 'S6']]),

    $c('GL-SICK-008', 'LVR-SICK-07', 'register (ruled by the owner through the development session on 2026-12-01; no counsel or accountant has signed)', null, [
        'rotation work, work, rest, rest anchored on the first day Mon 2027-03-01 (cycle 4); the rotation governs, not the weekday',
        'S = 14 scheduled days in the 28 days from 1 March; ceil(13 x 14 / 12) = 16 is below the floor, so M = 22',
        'day n = 1 March + 4 x intdiv(n-1, 2) + (n-1) mod 2 days',
        'day 22: +40 +1 = Sun 11 April, full. Day 23: +44 = Wed 14 April, half',
    ], [$ap('R1', '2027-03-01', '2027-05-31', 46)], ['tiers' => [['m' => 22, 'dates' => ['2027-04-11' => 'full', '2027-04-14' => 'half']]]], [
        'employee' => ['rotation' => ['anchor' => '2027-03-01', 'steps' => ['S1', 'S1', null, null]]],
    ]),

    $c('GL-SICK-009', 'LVR-SICK-07', 'register (ruled by the owner through the development session on 2026-12-01; no counsel or accountant has signed)', null, [
        'Monday to Friday for the first 14 days (to Sun 2027-03-14), Monday to Saturday from Mon 15 March',
        'S = 10 + 12 = 22 scheduled days in the 28 days from Mon 1 March; M = max(22, ceil(13 x 22 / 12) = ceil(23.83) = 24) = 24',
        'days 1 to 10: 1 to 5 and 8 to 12 March; day 11 = Mon 15 March; day 22 = Sat 27 March, full',
        'day 23: Mon 29 March, full (it is half at M = 22). Day 24: Tue 30 March, full. Day 25: Wed 31 March, half',
    ], [$ap('R1', '2027-03-01', '2027-03-31', 25)], ['tiers' => [['m' => 24, 'dates' => [
        '2027-03-27' => 'full', '2027-03-29' => 'full', '2027-03-30' => 'full', '2027-03-31' => 'half',
    ]]]], [
        'employee' => ['assignments' => [['shift' => 'S1', 'from' => '2024-01-01', 'to' => '2027-03-14'], ['shift' => 'S6', 'from' => '2027-03-15']]],
    ]),

    $c('GL-SICK-010', 'LVR-SICK-07', 'register (ruled by the owner through the development session on 2026-12-01; no counsel or accountant has signed)', null, [
        'as GL-SICK-009, but Monday to Friday through Sun 2027-03-28 and Monday to Saturday only from Mon 29 March: after the 28 days',
        'S = 20 scheduled days in the 28 days from Mon 1 March; ceil(13 x 20 / 12) = ceil(21.67) = 22, so M = 22',
        'days 1 to 20: 1 to 26 March on Monday to Friday; day 21 = Mon 29 March; day 22 = Tue 30 March, full. Day 23: Wed 31 March, half',
    ], [$ap('R1', '2027-03-01', '2027-03-31', 23)], ['tiers' => [['m' => 22, 'dates' => ['2027-03-30' => 'full', '2027-03-31' => 'half']]]], [
        'employee' => ['assignments' => [['shift' => 'S1', 'from' => '2024-01-01', 'to' => '2027-03-28'], ['shift' => 'S6', 'from' => '2027-03-29']]],
    ]),

    $c('GL-SICK-015', 'LVR-SICK-07', 'register (ruled by the owner through the development session on 2026-12-01; no counsel or accountant has signed)', null, [
        'six-day shift, 26 charged days from Mon 2026-06-01: the first day is before 2027-01-01, so M is the working days per month, 22',
        'day n = 1 June + 7 x intdiv(n-1, 6) + (n-1) mod 6 days: day 22 = Thu 25 June, full. Day 23: Fri 26 June, half',
        'day 26: Tue 30 June, half',
    ], [$ap('R1', '2026-06-01', '2026-06-30', 26)], ['tiers' => [['m' => 22, 'dates' => ['2026-06-25' => 'full', '2026-06-26' => 'half', '2026-06-30' => 'half']]]], [
        'employee' => ['shift' => 'S6'],
    ]),

    $c('GL-SICK-016', 'LVR-SICK-07', 'register (ruled by the owner through the development session on 2026-12-01; no counsel or accountant has signed)', null, [
        'a type counted in calendar days: S = 28 whatever the person works, so M = max(22, ceil(13 x 28 / 12) = ceil(30.33) = 31) = 31',
        '33 calendar days from Mon 2027-03-01: day 31 = Wed 31 March, full. Day 32 = Thu 1 April, half',
    ], [$ap('R1', '2027-03-01', '2027-04-02', 33)], ['tiers' => [['m' => 31, 'dates' => ['2027-03-31' => 'full', '2027-04-01' => 'half']]]], [
        'type' => [...$sick, 'counts_calendar_days' => true],
    ]),

    $c('GL-SICK-011', ['LVR-SICK-11', 'LVR-SICK-01'], 'register (ruled by the owner through the development session on 2026-12-01; no counsel or accountant has signed)', null, [
        'the organisation has switched on "sick leave in probation is unpaid"; hired Mon 2027-01-04, Monday to Friday, probation date Fri 2027-04-30',
        'the 60th working day is the Friday of the 12th week: 4 January + 11 x 7 + 4 = Fri 2027-03-26 (the earlier of that and 30 April)',
        'a 5-day request in week 5 (Mon 1 to Fri 5 February) is inside probation: accepted, and tagged probation_sick',
    ], [], ['after' => [['refused' => false, 'requests' => ['R1' => ['tag' => 'probation_sick']], 'probation_unknown' => false]]], [
        'now' => '2027-02-01 09:00',
        'org' => ['sick_probation_unpaid' => true],
        'employee' => ['hire_date' => '2027-01-04', 'status' => 'probation', 'probation_end_date' => '2027-04-30'],
        'act' => [['do' => 'file', 'key' => 'R1', 'from' => '2027-02-01', 'to' => '2027-02-05', 'by' => 'hr']],
    ]),

    $c('GL-SICK-012', ['LVR-SICK-11', 'LVR-SICK-06'], 'register (ruled by the owner through the development session on 2026-12-01; no counsel or accountant has signed)', null, [
        'as GL-SICK-011. A request of 22 charged days, Mon 2027-02-01 to Tue 2027-03-02 (5 + 5 + 5 + 5 + 2), is inside probation: tagged, and it neither opens nor counts in an Art. 85 period',
        'a request from Mon 2027-03-29, the Monday after the 60th working day (Fri 26 March), to Fri 2 April is a first request: it opens a period, day 1 at full pay, M = 22',
        'with the 22 probation days counted it would be days 23 to 27: half pay',
    ], [], [
        'after' => [
            ['refused' => false, 'requests' => ['R1' => ['tag' => 'probation_sick']]],
            ['refused' => false],
            ['refused' => false, 'requests' => ['R2' => ['tag' => null]]],
            ['refused' => false],
        ],
        'tiers' => [['m' => 22, 'dates' => ['2027-02-01' => 'probation', '2027-03-02' => 'probation', '2027-03-29' => 'full', '2027-04-02' => 'full']]],
    ], [
        'now' => '2027-02-01 09:00',
        'org' => ['sick_probation_unpaid' => true],
        'employee' => ['hire_date' => '2027-01-04', 'status' => 'probation', 'probation_end_date' => '2027-04-30'],
        'act' => [
            ['do' => 'file', 'key' => 'R1', 'from' => '2027-02-01', 'to' => '2027-03-02', 'by' => 'hr'],
            ['do' => 'approve', 'key' => 'R1', 'by' => 'hr2'],
            ['do' => 'file', 'key' => 'R2', 'from' => '2027-03-29', 'to' => '2027-04-02', 'by' => 'hr'],
            ['do' => 'approve', 'key' => 'R2', 'by' => 'hr2'],
        ],
    ]),

    $c('GL-SICK-013', 'LVR-SICK-11', 'register (ruled by the owner through the development session on 2026-12-01; no counsel or accountant has signed)', null, [
        'as GL-SICK-011. A request from Mon 2027-03-22 to Wed 2027-03-31 spans the 60th working day (Fri 26 March)',
        'it is refused: 422, https://ethr.et/errors/sick-spans-probation; HR files it as two requests',
    ], [], ['after' => [['refused' => true, 'status' => 422, 'type' => 'https://ethr.et/errors/sick-spans-probation']]], [
        'now' => '2027-02-01 09:00',
        'org' => ['sick_probation_unpaid' => true],
        'employee' => ['hire_date' => '2027-01-04', 'status' => 'probation', 'probation_end_date' => '2027-04-30'],
        'act' => [['do' => 'file', 'key' => 'R1', 'from' => '2027-03-22', 'to' => '2027-03-31', 'by' => 'hr']],
    ]),

    $c('GL-SICK-014', 'LVR-SICK-11', 'register (ruled by the owner through the development session on 2026-12-01; no counsel or accountant has signed)', null, [
        'the setting is on, the person is on probation and has no probation date: they are not in probation (full pay, an ordinary period) and approvers are told the date is unknown',
        'Mon 2027-02-01 to Fri 5 February: accepted, no tag, probation_unknown true; day 1 is full at M = 22',
    ], [], [
        'after' => [['refused' => false, 'requests' => ['R1' => ['tag' => null]], 'probation_unknown' => true], ['refused' => false]],
        'tiers' => [['m' => 22, 'dates' => ['2027-02-01' => 'full', '2027-02-05' => 'full']]],
    ], [
        'now' => '2027-02-01 09:00',
        'org' => ['sick_probation_unpaid' => true],
        'employee' => ['hire_date' => '2027-01-04', 'status' => 'probation', 'probation_end_date' => null],
        'act' => [
            ['do' => 'file', 'key' => 'R1', 'from' => '2027-02-01', 'to' => '2027-02-05', 'by' => 'hr'],
            ['do' => 'approve', 'key' => 'R1', 'by' => 'hr2'],
        ],
    ]),

    $c('GL-SICK-017', 'LVR-SICK-11', 'register (ruled by the owner through the development session on 2026-12-01; no counsel or accountant has signed)', null, [
        'the setting is off (the default): the same request as GL-SICK-011 is paid in full, an ordinary Art. 85 request, no tag',
        'Mon 2027-02-01 to Fri 5 February: full at M = 22',
    ], [], [
        'after' => [['refused' => false, 'requests' => ['R1' => ['tag' => null]], 'probation_unknown' => false], ['refused' => false]],
        'tiers' => [['m' => 22, 'dates' => ['2027-02-01' => 'full', '2027-02-05' => 'full']]],
    ], [
        'now' => '2027-02-01 09:00',
        'employee' => ['hire_date' => '2027-01-04', 'status' => 'probation', 'probation_end_date' => '2027-04-30'],
        'act' => [
            ['do' => 'file', 'key' => 'R1', 'from' => '2027-02-01', 'to' => '2027-02-05', 'by' => 'hr'],
            ['do' => 'approve', 'key' => 'R1', 'by' => 'hr2'],
        ],
    ]),

    $c('GL-SICK-018', 'LVR-SICK-11', 'register (ruled by the owner through the development session on 2026-12-01; no counsel or accountant has signed)', null, [
        'the setting is off when R1 (Mon 2027-02-01 to Fri 5 February) is filed and approved: it stays paid, a full-pay day 1 of an ordinary period',
        'the organisation then switches it on, on 2027-02-01. R2 (Mon 2027-02-08 to Fri 12 February) is filed after that: tagged probation_sick',
        'R1 is not changed by the switch',
    ], [], [
        'after' => [
            ['refused' => false, 'requests' => ['R1' => ['tag' => null]]],
            ['refused' => false],
            ['refused' => false],
            ['refused' => false, 'requests' => ['R2' => ['tag' => 'probation_sick']]],
            ['refused' => false],
        ],
        'tiers' => [['m' => 22, 'dates' => ['2027-02-01' => 'full', '2027-02-05' => 'full', '2027-02-08' => 'probation', '2027-02-12' => 'probation']]],
    ], [
        'now' => '2027-02-01 09:00',
        'employee' => ['hire_date' => '2027-01-04', 'status' => 'probation', 'probation_end_date' => '2027-04-30'],
        'act' => [
            ['do' => 'file', 'key' => 'R1', 'from' => '2027-02-01', 'to' => '2027-02-05', 'by' => 'hr'],
            ['do' => 'approve', 'key' => 'R1', 'by' => 'hr2'],
            ['do' => 'set_probation_setting', 'on' => true],
            ['do' => 'file', 'key' => 'R2', 'from' => '2027-02-08', 'to' => '2027-02-12', 'by' => 'hr'],
            ['do' => 'approve', 'key' => 'R2', 'by' => 'hr2'],
        ],
    ]),
];
