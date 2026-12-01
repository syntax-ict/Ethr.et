<?php

declare(strict_types=1);

use App\Models\Shift;

/**
 * The two-segment shift on the model (docs/audit/SPLIT-SHIFT-PLAN-2026-11-30.md).
 * Every figure is typed by hand. 2026-10-12 is a Monday; the zone is the
 * tenant's, UTC+3 all year.
 */
const SEG_ZONE = 'Africa/Addis_Ababa';
const SEG_DATE = '2026-10-12';

function segShift(array $attributes): Shift
{
    return new Shift($attributes + ['break_minutes' => 0]);
}

/** Minutes since midnight of $date as the local clock reads, for readable assertions. */
function segClock(Carbon\Carbon $instant): string
{
    return $instant->setTimezone(SEG_ZONE)->format('Y-m-d H:i');
}

test('a plain shift has one segment equal to its window and no gap', function () {
    $shift = segShift(['start_time' => '08:00', 'end_time' => '17:00', 'break_minutes' => 60]);

    expect($shift->isSplit())->toBeFalse();

    $segments = $shift->segmentsOn(SEG_DATE, SEG_ZONE);
    $window = $shift->windowOn(SEG_DATE, SEG_ZONE);

    expect($segments)->toHaveCount(1)
        ->and($segments[0][0]->equalTo($window[0]))->toBeTrue()
        ->and($segments[0][1]->equalTo($window[1]))->toBeTrue()
        ->and($shift->gapMinutesOn(SEG_DATE, SEG_ZONE))->toBe(0)
        ->and($shift->scheduledMinutesOn(SEG_DATE, SEG_ZONE))->toBe(480);
});

test('a split day shift has two segments, a 120 minute gap and 480 scheduled', function () {
    $shift = segShift(['start_time' => '08:00', 'end_time' => '18:00', 'split_out_time' => '12:00', 'split_in_time' => '14:00']);

    expect($shift->isSplit())->toBeTrue();

    $segments = $shift->segmentsOn(SEG_DATE, SEG_ZONE);

    expect($segments)->toHaveCount(2)
        ->and(segClock($segments[0][0]))->toBe('2026-10-12 08:00')
        ->and(segClock($segments[0][1]))->toBe('2026-10-12 12:00')
        ->and(segClock($segments[1][0]))->toBe('2026-10-12 14:00')
        ->and(segClock($segments[1][1]))->toBe('2026-10-12 18:00')
        ->and($shift->gapMinutesOn(SEG_DATE, SEG_ZONE))->toBe(120)
        ->and($shift->scheduledMinutesOn(SEG_DATE, SEG_ZONE))->toBe(480);
});

test('a split shift still deducts its fixed break and its window is unchanged', function () {
    $shift = segShift(['start_time' => '08:00', 'end_time' => '18:00', 'split_out_time' => '12:00', 'split_in_time' => '14:00', 'break_minutes' => 15]);

    [$start, $end] = $shift->windowOn(SEG_DATE, SEG_ZONE);

    expect(segClock($start))->toBe('2026-10-12 08:00')
        ->and(segClock($end))->toBe('2026-10-12 18:00')
        ->and($shift->scheduledMinutesOn(SEG_DATE, SEG_ZONE))->toBe(465);
});

test('times read back from the database with seconds behave the same', function () {
    $shift = segShift(['start_time' => '08:00:00', 'end_time' => '18:00:00', 'split_out_time' => '12:00:00', 'split_in_time' => '14:00:00']);

    expect($shift->gapMinutesOn(SEG_DATE, SEG_ZONE))->toBe(120)
        ->and($shift->scheduledMinutesOn(SEG_DATE, SEG_ZONE))->toBe(480);
});

test('a split night shift puts a time at or before its start on the next day', function () {
    // 22:00-06:00, out 23:30 (same evening), in 01:00 (after midnight).
    $shift = segShift(['start_time' => '22:00', 'end_time' => '06:00', 'split_out_time' => '23:30', 'split_in_time' => '01:00']);

    $segments = $shift->segmentsOn(SEG_DATE, SEG_ZONE);

    expect($shift->crossesMidnight())->toBeTrue()
        ->and(segClock($segments[0][0]))->toBe('2026-10-12 22:00')
        ->and(segClock($segments[0][1]))->toBe('2026-10-12 23:30')
        ->and(segClock($segments[1][0]))->toBe('2026-10-13 01:00')
        ->and(segClock($segments[1][1]))->toBe('2026-10-13 06:00')
        ->and($shift->gapMinutesOn(SEG_DATE, SEG_ZONE))->toBe(90)
        ->and($shift->scheduledMinutesOn(SEG_DATE, SEG_ZONE))->toBe(390);
});

test('a split night shift whose first segment also ends after midnight', function () {
    // 22:00-08:00, out 02:00, in 03:00: both split times are the next morning.
    $shift = segShift(['start_time' => '22:00', 'end_time' => '08:00', 'split_out_time' => '02:00', 'split_in_time' => '03:00']);

    $segments = $shift->segmentsOn(SEG_DATE, SEG_ZONE);

    expect(segClock($segments[0][1]))->toBe('2026-10-13 02:00')
        ->and(segClock($segments[1][0]))->toBe('2026-10-13 03:00')
        ->and($shift->gapMinutesOn(SEG_DATE, SEG_ZONE))->toBe(60)
        ->and($shift->scheduledMinutesOn(SEG_DATE, SEG_ZONE))->toBe(540);
});

test('a split with only one column set is a plain shift', function (array $split) {
    $shift = segShift(['start_time' => '08:00', 'end_time' => '18:00'] + $split);

    expect($shift->isSplit())->toBeFalse()
        ->and($shift->segmentsOn(SEG_DATE, SEG_ZONE))->toHaveCount(1)
        ->and($shift->gapMinutesOn(SEG_DATE, SEG_ZONE))->toBe(0)
        ->and($shift->scheduledMinutesOn(SEG_DATE, SEG_ZONE))->toBe(600);
})->with([
    'out only' => [['split_out_time' => '12:00', 'split_in_time' => null]],
    'in only' => [['split_out_time' => null, 'split_in_time' => '14:00']],
]);
