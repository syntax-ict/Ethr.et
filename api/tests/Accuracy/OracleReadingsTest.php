<?php

declare(strict_types=1);

use Tests\Accuracy\Oracle\CaseAdapter;
use Tests\Accuracy\Oracle\Undecided;
use Tests\Accuracy\OracleComparer;

/*
 * Tests of the oracle only; they assert nothing about the engine.
 *
 * An Undecided rule blanks a field only when its readings would give different
 * answers for that input. Each row below puts one input on the boundary where
 * two readings differ and names the field that must come back Undecided, the
 * rule it must name and the baseline reading it carries; and a control moved
 * one second or one minute off the boundary, where the same field must be
 * answered. Rows are cases in the case-file format, without `expect`.
 */

/** @return array<string, array<string, mixed>> */
function oracleReadingsShifts(): array
{
    return require __DIR__.'/fixtures/shifts.php';
}

/** @return array<string, string> the fixture the tests pass to the oracle, which may not read it itself */
function oracleReadingsEffective(): array
{
    return require __DIR__.'/fixtures/effective-dates.php';
}

/** @return array{type: string, at: string, method: string} */
function oracleReadingsIn(string $at, string $method = 'web'): array
{
    return ['type' => 'in', 'at' => $at, 'method' => $method];
}

/** @return array{type: string, at: string, method: string} */
function oracleReadingsOut(string $at, string $method = 'web'): array
{
    return ['type' => 'out', 'at' => $at, 'method' => $method];
}

/** @return array{type: string, in: string, out: string, method: string} */
function oracleReadingsManual(string $in, string $out, string $method = 'manual'): array
{
    return ['type' => 'manual', 'in' => $in, 'out' => $out, 'method' => $method];
}

/**
 * @param  list<string|int>  $path
 */
function oracleReadingsField(array $answer, array $path): mixed
{
    $node = $answer;
    foreach ($path as $key) {
        $node = $node[$key];
    }

    return $node;
}

/**
 * @return array<string, array{row: array<string, mixed>}>
 */
function oracleReadingsDataset(): array
{
    $d = '2026-10-13';
    $next = '2026-10-14';

    $rows = [
        'AR-OT-13 S2, holiday on the second day' => [
            'case' => ['shift' => 'S2', 'punches' => [oracleReadingsIn('21:58'), oracleReadingsOut('+1 07:30')], 'setup' => ['holiday' => $next]],
            'path' => ['days', $d, 'overtime'], 'rule' => 'AR-OT-13', 'baseline' => ['normal' => 90], 'values' => [['normal' => 90], ['holiday' => 90]],
            // the span ends before the second day's overtime begins
            'control' => ['shift' => 'S2', 'punches' => [oracleReadingsIn('21:58'), oracleReadingsOut('+1 05:00')], 'setup' => ['holiday' => $next]],
        ],
        'AR-OT-13 S2, holiday on the first day' => [
            'case' => ['shift' => 'S2', 'punches' => [oracleReadingsIn('21:58'), oracleReadingsOut('+1 07:30')], 'setup' => ['holiday' => $d]],
            'path' => ['days', $d, 'overtime'], 'rule' => 'AR-OT-13', 'baseline' => ['holiday' => 92, 'holiday_night' => 480], 'values' => [['holiday' => 92, 'holiday_night' => 480], ['holiday' => 2, 'holiday_night' => 120, 'normal' => 90, 'night' => 360]],
            // the same night with no holiday anywhere near it
            'control' => ['shift' => 'S2', 'punches' => [oracleReadingsIn('21:58'), oracleReadingsOut('+1 07:30')], 'setup' => ['holiday' => '2026-10-20']],
        ],
        'AR-ABS-08 a record on a day of approved leave' => [
            'case' => ['shift' => 'S1', 'punches' => [oracleReadingsIn('08:30'), oracleReadingsOut('19:00')], 'setup' => ['leave' => [$d, $d]]],
            'path' => ['days', $d, 'overtime'], 'rule' => 'AR-ABS-08', 'baseline' => ['normal' => 90], 'values' => [['normal' => 90], ['rest_day' => 630]],
            'control' => ['shift' => 'S1', 'punches' => [oracleReadingsIn('08:30'), oracleReadingsOut('19:00')], 'setup' => ['leave' => [$next, $next]]],
        ],
    ];

    return array_map(static fn (array $row): array => ['row' => $row], $rows);
}

it('blanks a field on the boundary and answers it one step away', function (array $row): void {
    $shifts = oracleReadingsShifts();

    $blank = oracleReadingsField(CaseAdapter::run($row['case'], $shifts, null, oracleReadingsEffective()), $row['path']);
    expect($blank)->toBeInstanceOf(Undecided::class);
    expect($blank->rules)->toBe([$row['rule']]);
    expect($blank->literal)->toEqual($row['baseline']);
    expect($blank->values)->toEqual($row['values']);
    expect($blank->values[0])->toEqual($row['baseline']);

    $control = oracleReadingsField(CaseAdapter::run($row['control'], $shifts, null, oracleReadingsEffective()), $row['path']);
    expect($control)->not->toBeInstanceOf(Undecided::class);
})->with(oracleReadingsDataset());

/**
 * Ruled 2026-12-01: AR-CLOCK-06, AR-CLOCK-07, AR-STATUS-07, AR-NIGHT-05 and AR-DAY-12 are Decided. Each input that
 * used to blank a field is now answered, and the answer is the ruling's: every punch is cut to the whole minute,
 * "within" and the closing windows include the boundary.
 *
 * @return array<string, array{row: array<string, mixed>}>
 */
function oracleReadingsRuledDataset(): array
{
    $d = '2026-10-13';
    $rows = [
        'AR-CLOCK-06 early departure 17:14:30 is 17:14, early by 16' => [
            'case' => ['shift' => 'S1', 'punches' => [oracleReadingsIn('08:30'), oracleReadingsOut('17:14:30')]],
            'path' => ['days', $d, 'status'], 'value' => 'early_leave',
        ],
        'AR-CLOCK-06 early minutes of a check-out at 17:14:30' => [
            'case' => ['shift' => 'S1', 'punches' => [oracleReadingsIn('08:30'), oracleReadingsOut('17:14:30')]],
            'path' => ['days', $d, 'early'], 'value' => 16,
        ],
        'AR-CLOCK-06 break out 10:00:00, in 13:00:30 is 180 minutes: one record' => [
            'case' => ['shift' => 'S1', 'punches' => [oracleReadingsIn('08:25'), oracleReadingsOut('10:00:00'), oracleReadingsIn('13:00:30')]],
            'path' => ['live'], 'value' => 1,
        ],
        'AR-CLOCK-06 break out 10:00:50, in 13:01:10 is 181 minutes: two records' => [
            'case' => ['shift' => 'S1', 'punches' => [oracleReadingsIn('08:25'), oracleReadingsOut('10:00:50'), oracleReadingsIn('13:01:10')]],
            'path' => ['live'], 'value' => 2,
        ],
        'AR-CLOCK-07 17:45:30 to 22:00:40' => [
            'case' => ['shift' => 'S1', 'punches' => [oracleReadingsIn('17:45:30'), oracleReadingsOut('22:00:40')]],
            'path' => ['days', $d, 'overtime'], 'value' => ['normal' => 255],
        ],
        'AR-STATUS-07 a check-in at 08:45:11 is present' => [
            'case' => ['shift' => 'S1', 'punches' => [oracleReadingsIn('08:45:11'), oracleReadingsOut('17:34')]],
            'path' => ['days', $d, 'late'], 'value' => 0,
        ],
        'AR-NIGHT-05 check-out exactly 14 hours after check-in' => [
            'case' => ['shift' => 'S1', 'punches' => [oracleReadingsIn('19:00'), oracleReadingsOut('+1 09:00')]],
            'path' => ['outcomes', 1], 'value' => 'ok',
        ],
        'AR-NIGHT-05 check-out 14 hours and a minute after check-in' => [
            'case' => ['shift' => 'S1', 'punches' => [oracleReadingsIn('19:00'), oracleReadingsOut('+1 09:01')]],
            'path' => ['outcomes', 1], 'value' => 'refused:no_open_check_in',
        ],
        'AR-NIGHT-05 check-out exactly 6 hours after shift end' => [
            'case' => ['shift' => 'S2', 'punches' => [oracleReadingsIn('21:55'), oracleReadingsOut('+1 12:00')]],
            'path' => ['outcomes', 1], 'value' => 'ok',
        ],
        'AR-NIGHT-05 an Automatic punch next morning with no shift closes the record' => [
            'case' => ['shift' => null, 'punches' => [oracleReadingsIn('19:00'), ['type' => 'auto', 'at' => '+1 08:00', 'method' => 'kiosk']]],
            'path' => ['days', $d, 'check_out'], 'value' => '2026-10-14 08:00:00',
        ],
        'AR-NIGHT-05 an Automatic punch 24 hours later does not' => [
            'case' => ['shift' => null, 'punches' => [oracleReadingsIn('19:00'), ['type' => 'auto', 'at' => '+1 19:30', 'method' => 'kiosk']]],
            'path' => ['days', $d, 'check_out'], 'value' => null,
        ],
        'AR-DAY-12 an Automatic punch exactly 5 minutes after the check-in is a repeat' => [
            'case' => ['shift' => 'S1', 'punches' => [oracleReadingsIn('08:00:30'), ['type' => 'auto', 'at' => '08:05:10', 'method' => 'kiosk']]],
            'path' => ['outcomes', 1], 'value' => 'duplicate',
        ],
        'AR-AUTO-04 an Automatic punch at 17:33 replaces the automatic check-out' => [
            'case' => ['shift' => 'S1', 'punches' => [oracleReadingsIn('08:30'), ['type' => 'auto', 'at' => '17:33', 'method' => 'kiosk']], 'setup' => ['auto_checkout' => 0], 'auto_runs' => ['17:31']],
            'path' => ['days', $d, 'check_out'], 'value' => '2026-10-13 17:33:00',
        ],
    ];

    return array_map(static fn (array $row): array => ['row' => $row], $rows);
}

it('answers the boundaries the 2026-12-01 rulings settled', function (array $row): void {
    $answer = oracleReadingsField(CaseAdapter::run($row['case'], oracleReadingsShifts(), null, oracleReadingsEffective()), $row['path']);

    expect($answer)->not->toBeInstanceOf(Undecided::class);
    expect($answer)->toBe($row['value']);
})->with(oracleReadingsRuledDataset());

/**
 * What the person is told for a repeat (same method, in another cut minute within 5 minutes) or a
 * merged second check-in is not stated (AR-DAY-03): no opinion, while the
 * record is still answered.
 *
 * @return array<string, array{row: array<string, mixed>}>
 */
function oracleReadingsOutcomeDataset(): array
{
    $rows = [
        'AR-DAY-03 same method, next cut minute' => [
            'case' => ['shift' => 'S1', 'punches' => [oracleReadingsIn('08:25:40'), oracleReadingsIn('08:26:10')]],
            'control' => ['shift' => 'S1', 'punches' => [oracleReadingsIn('08:25:10'), oracleReadingsIn('08:25:50')]],
        ],
        'AR-DAY-03 other method, 3 minutes apart' => [
            'case' => ['shift' => 'S1', 'punches' => [oracleReadingsIn('08:25', 'mobile'), oracleReadingsIn('08:28', 'kiosk')]],
            'control' => ['shift' => 'S1', 'punches' => [oracleReadingsIn('08:25', 'mobile'), oracleReadingsIn('08:31', 'kiosk')]],
        ],
    ];

    return array_map(static fn (array $row): array => ['row' => $row], $rows);
}

it('gives no opinion on what a repeat is answered with, and still answers the record', function (array $row): void {
    $shifts = oracleReadingsShifts();

    $answer = CaseAdapter::run($row['case'], $shifts, null, oracleReadingsEffective());
    expect($answer['outcomes'][0])->toBe('ok');
    expect($answer['outcomes'][1])->toBeNull();
    expect($answer['live'])->toBe(1);
    expect($answer['days']['2026-10-13']['check_in'])->toBe('2026-10-13 08:25:00');

    // in the same cut minute, or past the window, a duplicate is stated (AR-DAY-02)
    $control = CaseAdapter::run($row['control'], $shifts, null, oracleReadingsEffective());
    expect($control['outcomes'][1])->toBe('duplicate');
})->with(oracleReadingsOutcomeDataset());

it('refuses a punch dated after the termination date and counts one on or before it (AR-DAY-10)', function (): void {
    $shifts = oracleReadingsShifts();
    $d = '2026-10-13';
    $punches = [oracleReadingsIn('08:30'), oracleReadingsOut('17:30'), oracleReadingsIn('+1 08:30')];

    $left = CaseAdapter::run(['shift' => 'S1', 'punches' => $punches, 'setup' => ['termination_date' => $d]], $shifts, [$d, '2026-10-14'], oracleReadingsEffective());
    expect($left['outcomes'])->toBe(['ok', 'ok', 'refused:employee_has_left']);
    expect($left['live'])->toBe(1);
    expect($left['days']['2026-10-14']['class'])->toBe('not_employed');
    expect($left['days']['2026-10-14']['live'])->toBe(0);
    expect($left['days'][$d]['check_out'])->toBe('2026-10-13 17:30:00');

    // the day after is the person's last day: the same punch counts
    $stays = CaseAdapter::run(['shift' => 'S1', 'punches' => $punches, 'setup' => ['termination_date' => '2026-10-14']], $shifts, [$d, '2026-10-14'], oracleReadingsEffective());
    expect($stays['outcomes'])->toBe(['ok', 'ok', 'ok']);
    expect($stays['live'])->toBe(2);
    expect($stays['days']['2026-10-14']['class'])->toBe('workday');
});

it('runs the automatic check-out job in arrival order with the punches (AR-AUTO-01, AR-AUTO-03)', function (): void {
    $shifts = oracleReadingsShifts();
    $d = '2026-10-13';
    $on = ['auto_checkout' => true];

    // a forgotten check-out is closed at the shift's end by the evening run; a later run finds nothing
    $answer = CaseAdapter::run(['shift' => 'S1', 'punches' => [oracleReadingsIn('08:30')], 'setup' => $on, 'auto_runs' => ['19:40', '19:50']], $shifts, null, oracleReadingsEffective());
    expect($answer['days'][$d]['check_out'])->toBe('2026-10-13 17:30:00');
    expect($answer['days'][$d]['metadata'])->toBe(['auto_checkout' => true]);
    expect($answer['days'][$d]['worked'])->toBe(480);

    // a run before shift end plus the setting closes nothing; the next one does
    $early = CaseAdapter::run(['shift' => 'S1', 'punches' => [oracleReadingsIn('08:30')], 'setup' => $on, 'auto_runs' => ['19:20']], $shifts, null, oracleReadingsEffective());
    expect($early['days'][$d]['check_out'])->toBeNull();
    $both = CaseAdapter::run(['shift' => 'S1', 'punches' => [oracleReadingsIn('08:30')], 'setup' => $on, 'auto_runs' => ['19:20', '19:40']], $shifts, null, oracleReadingsEffective());
    expect($both['days'][$d]['check_out'])->toBe('2026-10-13 17:30:00');

    // runs between punches: each day's forgotten check-out is closed by that evening's run
    $two = CaseAdapter::run(['shift' => 'S1', 'punches' => [oracleReadingsIn('08:30'), oracleReadingsIn('+1 08:30')], 'setup' => $on, 'auto_runs' => ['19:40', '+1 19:40']], $shifts, null, oracleReadingsEffective());
    expect($two['live'])->toBe(2);
    expect($two['days'][$d]['check_out'])->toBe('2026-10-13 17:30:00');
    expect($two['days']['2026-10-14']['check_out'])->toBe('2026-10-14 17:30:00');

    // with only the second evening's run, the first day is closed by that run too (within two days)
    $late = CaseAdapter::run(['shift' => 'S1', 'punches' => [oracleReadingsIn('08:30'), oracleReadingsIn('+1 08:30')], 'setup' => $on, 'auto_runs' => ['+1 19:40']], $shifts, null, oracleReadingsEffective());
    expect($late['days']['2026-10-14']['check_out'])->toBe('2026-10-14 17:30:00');

    // the person's own later check-out replaces an automatic one
    $own = CaseAdapter::run(['shift' => 'S1', 'punches' => [oracleReadingsIn('08:30'), oracleReadingsOut('20:00')], 'setup' => $on, 'auto_runs' => ['19:40']], $shifts, null, oracleReadingsEffective());
    expect($own['outcomes'])->toBe(['ok', 'ok']);
    expect($own['days'][$d]['check_out'])->toBe('2026-10-13 20:00:00');
    expect($own['days'][$d]['metadata'])->toBe(['auto_checkout' => false]);

    expect(fn () => CaseAdapter::run(['shift' => 'S1', 'punches' => [], 'setup' => $on, 'auto_runs' => ['19:40'], 'auto_run_at' => '19:40'], $shifts, null, oracleReadingsEffective()))
        ->toThrow(InvalidArgumentException::class, 'not both');
});

it('answers check-in and check-out with their date, and compares a hand value of either form', function (): void {
    $shifts = oracleReadingsShifts();
    $answer = CaseAdapter::run(['shift' => 'S2', 'punches' => [oracleReadingsIn('21:55'), oracleReadingsOut('+1 06:05')]], $shifts, null, oracleReadingsEffective());
    expect($answer['days']['2026-10-13']['check_in'])->toBe('2026-10-13 21:55:00');
    expect($answer['days']['2026-10-13']['check_out'])->toBe('2026-10-14 06:05:00');

    $compare = static fn (array $hand): array => OracleComparer::compare(['expect' => ['days' => ['2026-10-13' => $hand]]], $answer);
    expect($compare(['check_in' => '21:55', 'check_out' => '06:05'])['mismatches'])->toBe([]);
    expect($compare(['check_out' => '06:05:00'])['mismatches'])->toBe([]);
    expect($compare(['check_out' => '2026-10-14 06:05'])['mismatches'])->toBe([]);
    expect($compare(['check_out' => '2026-10-14 06:05:00'])['mismatches'])->toBe([]);
    expect($compare(['check_out' => '2026-10-13 06:05'])['mismatches'])->not->toBe([]);
    expect($compare(['check_out' => '06:06'])['mismatches'])->not->toBe([]);
});

/*
 * Ruled 2026-12-01, amended 2026-12-02: AR-MIN-08, AR-MIN-09 and AR-OT-14 are Decided from the date in
 * attendance.day_reading (2027-01-01) and no longer readings, so no field on these inputs is Undecided. Before the
 * date they read as AR-MIN-18 says (each record its own break, only the record that pays counts in the day, a
 * chain is one group and the longest span pays); from it, as DayReader reads them. Each row is one input read on a
 * day before the date and on a day after it. The values are worked by hand from the register.
 *
 * @return array<string, array{row: array<string, mixed>}>
 */
function oracleReadingsDayDataset(): array
{
    $before = '2026-10-13';
    $after = '2027-01-13';
    $second = fn (): array => [oracleReadingsIn('08:25'), oracleReadingsOut('16:00'), oracleReadingsIn('17:45'), oracleReadingsOut('20:00')];
    $chain = fn (): array => [oracleReadingsManual('08:00', '18:00'), oracleReadingsManual('17:50', '21:00', 'csv'), oracleReadingsManual('20:50', '23:30')];
    $overlap = fn (): array => [oracleReadingsIn('08:20'), oracleReadingsOut('17:21'), oracleReadingsManual('07:21', '08:23')];

    $rows = [
        // 08:25 to 16:00 is 455 less 60, and 17:45 to 20:00 is 135 less 60: 395 + 75. Both pay: they do not overlap.
        'AR-MIN-08 a second session, before the date: each record its own break' => ['shift' => 'S1', 'day' => $before, 'punches' => $second(), 'path' => ['worked_day'], 'value' => 470],
        // 455 + 135 = 590 covered, the gap of 105 holds the break, nothing is taken.
        'AR-MIN-08 a second session, after the date: the gap holds the break' => ['shift' => 'S1', 'day' => $after, 'punches' => $second(), 'path' => ['worked_day'], 'value' => 590],
        // A chain: the longest span (08:00 to 18:00, 600) pays from 17:30 to 18:00.
        'AR-OT-14 a chain, before the date: the longest span pays its own overtime' => ['shift' => 'S1', 'day' => $before, 'punches' => $chain(), 'path' => ['overtime'], 'value' => ['normal' => 30]],
        // One group 08:00 to 23:30, carrier the 600 minute record: 17:30 to 22:00 normal, 22:00 to 23:30 night.
        'AR-OT-14 a chain, after the date: the group span is rated once' => ['shift' => 'S1', 'day' => $after, 'punches' => $chain(), 'path' => ['overtime'], 'value' => ['normal' => 270, 'night' => 90]],
        // 08:00 to 23:30 is 930 less the break once.
        'AR-MIN-09 a chain, after the date: the union less the break once' => ['shift' => 'S1', 'day' => $after, 'punches' => $chain(), 'path' => ['worked_day'], 'value' => 870],
        // The record that pays is 08:20 to 17:21, 541 less 60.
        'AR-MIN-09 an overlap, before the date: only the record that pays counts' => ['shift' => 'S1', 'day' => $before, 'punches' => $overlap(), 'path' => ['worked_day'], 'value' => 481],
        // 07:21 to 17:21 is 600 less the break once.
        'AR-MIN-09 an overlap, after the date: the time covered once' => ['shift' => 'S1', 'day' => $after, 'punches' => $overlap(), 'path' => ['worked_day'], 'value' => 540],
        // The same punches read on a date before the date by the oracle, which is given no date at all.
        'AR-MIN-12 with no date given every day reads as before' => ['shift' => 'S1', 'day' => $after, 'punches' => $overlap(), 'path' => ['worked_day'], 'value' => 481, 'effective' => []],
        // Open record: its check-in is the day's earliest, it covers nothing, and the day's early minutes are 0.
        'AR-MIN-14 an open record: early 0' => ['shift' => 'S1', 'day' => $after, 'punches' => [oracleReadingsIn('08:30'), oracleReadingsOut('12:00'), oracleReadingsIn('15:31')], 'path' => ['early_day'], 'value' => 0],
        // Split shift, one record or two, the same day: late 30 either way (AR-SPLIT-14).
        'AR-SPLIT-14 one record with a late return' => ['shift' => 'SP1', 'day' => $after, 'punches' => [oracleReadingsIn('08:00'), oracleReadingsOut('12:00'), oracleReadingsIn('14:30'), oracleReadingsOut('18:00')], 'path' => ['late_day'], 'value' => 30],
        'AR-SPLIT-14 two records with a late return' => ['shift' => 'SP1', 'day' => $after, 'punches' => [oracleReadingsManual('08:00', '12:00'), oracleReadingsManual('14:30', '18:00')], 'path' => ['late_day'], 'value' => 30],
    ];

    return array_map(static fn (array $row): array => ['row' => $row], $rows);
}

it('answers a day on both sides of the date of AR-MIN-12 with no field undecided', function (array $row): void {
    $effective = $row['effective'] ?? oracleReadingsEffective();
    $case = ['shift' => $row['shift'], 'day' => $row['day'], 'punches' => $row['punches']];
    $answer = oracleReadingsField(CaseAdapter::run($case, oracleReadingsShifts(), [$row['day']], $effective), ['days', $row['day'], ...$row['path']]);

    expect($answer)->not->toBeInstanceOf(Undecided::class);
    expect($answer)->toBe($row['value']);
})->with(oracleReadingsDayDataset());

it('gives no day keys before the date and every one from it (AR-MIN-12)', function (): void {
    $shifts = oracleReadingsShifts();
    $punches = [oracleReadingsIn('08:25'), oracleReadingsOut('10:00'), oracleReadingsIn('13:01'), oracleReadingsOut('17:30')];

    $before = CaseAdapter::run(['shift' => 'S1', 'day' => '2026-10-13', 'punches' => $punches], $shifts, null, oracleReadingsEffective())['days']['2026-10-13'];
    expect($before)->not->toHaveKey('late_day')->not->toHaveKey('missed_day')->not->toHaveKey('early_day');
    expect($before['records'][0])->not->toHaveKey('share');

    $after = CaseAdapter::run(['shift' => 'S1', 'day' => '2027-01-13', 'punches' => $punches], $shifts, null, oracleReadingsEffective())['days']['2027-01-13'];
    expect([$after['worked_day'], $after['late_day'], $after['early_day'], $after['missed_day']])->toBe([364, 0, 0, 121]);
    expect([$after['records'][0]['share'], $after['records'][1]['share']])->toBe([95, 269]);
});

it('reads each work date of one span by its own date (AR-MIN-12)', function (): void {
    // Dec 31 is before the date, Jan 1 is on it: the same overlapping punches read the two ways in one answer.
    $punches = [oracleReadingsIn('08:20'), oracleReadingsOut('17:21'), oracleReadingsManual('07:21', '08:23')];
    $shifts = oracleReadingsShifts();

    $answer = CaseAdapter::run(['shift' => 'S1', 'day' => '2026-12-31', 'punches' => $punches], $shifts, null, oracleReadingsEffective())['days']['2026-12-31'];
    expect($answer['worked_day'])->toBe(481);
    $answer = CaseAdapter::run(['shift' => 'S1', 'day' => '2027-01-01', 'punches' => $punches], $shifts, null, oracleReadingsEffective())['days']['2027-01-01'];
    expect($answer['worked_day'])->toBe(540);
});
