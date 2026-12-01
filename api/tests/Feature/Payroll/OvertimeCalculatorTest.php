<?php

declare(strict_types=1);

use App\Exceptions\PayrollRunRefused;
use App\Services\Payroll\OvertimeCalculator;
use Illuminate\Support\Carbon;

// Labour Proclamation 1156/2019 Art. 68(1). These were the repealed
// 377/2003 rates (1.25 / 1.5 / 2.0 / 2.5, no rest day) until 2026-10-01.
dataset('overtime_types', [
    'normal (1.5x)' => ['normal', 1.5],
    'night (1.75x)' => ['night', 1.75],
    'weekly rest day (2.0x)' => ['rest_day', 2.0],
    'public holiday (2.5x)' => ['holiday', 2.5],
    'public holiday night (2.5x)' => ['holiday_night', 2.5],
]);

test('applies correct multiplier for each overtime type', function (string $type, float $multiplier) {
    $calc = app(OvertimeCalculator::class);

    $salary = 480_000;
    $workingDays = 26;
    $hoursPerDay = 8;
    $overtimeMinutes = 480; // 8 hours

    $result = $calc->calculate($salary, $workingDays, $hoursPerDay, $overtimeMinutes, $type);

    $hourlyRate = $salary / ($workingDays * $hoursPerDay);
    $expected = (int) round($hourlyRate * 8 * $multiplier);

    expect($result)->toBe($expected);
})->with('overtime_types');

test('returns zero for zero overtime minutes', function () {
    $calc = app(OvertimeCalculator::class);
    expect($calc->calculate(480_000, 26, 8, 0))->toBe(0);
});

test('returns zero for negative overtime minutes', function () {
    $calc = app(OvertimeCalculator::class);
    expect($calc->calculate(480_000, 26, 8, -60))->toBe(0);
});

test('returns zero for zero working days', function () {
    $calc = app(OvertimeCalculator::class);
    expect($calc->calculate(480_000, 0, 8, 60))->toBe(0);
});

test('returns zero for zero hours per day', function () {
    $calc = app(OvertimeCalculator::class);
    expect($calc->calculate(480_000, 26, 0, 60))->toBe(0);
});

test('defaults to normal rate for unknown type', function () {
    $calc = app(OvertimeCalculator::class);

    $normal = $calc->calculate(480_000, 26, 8, 120, 'normal');
    $unknown = $calc->calculate(480_000, 26, 8, 120, 'invalid_type');

    expect($unknown)->toBe($normal);
});

test('handles partial hours correctly', function () {
    $calc = app(OvertimeCalculator::class);
    $result = $calc->calculate(480_000, 26, 8, 90);

    $hourlyRate = 480_000 / (26 * 8);
    $expected = (int) round($hourlyRate * 1.5 * 1.5);

    expect($result)->toBe($expected);
});

test('public-holiday night pays the public-holiday rate', function () {
    $calc = app(OvertimeCalculator::class);

    $normal = $calc->calculate(480_000, 26, 8, 120, 'normal');
    $holidayNight = $calc->calculate(480_000, 26, 8, 120, 'holiday_night');

    expect($holidayNight)->toBe((int) round($normal * 2.5 / 1.5));
});

// The guard on minutes, working days and hours (survivors 2fe61efce6c10d0a,
// a1635ea6f8830e31, 5b3178b4db2bcb15).
test('zero minutes pay 0 without resolving a rate', function () {
    $calc = app(OvertimeCalculator::class);

    // 2000-01-01 is before any row of overtime.minimum_rates, so resolving the rates refuses.
    $before = Carbon::parse('2000-01-01');
    expect(fn () => $calc->ratesFor(null, $before))->toThrow(PayrollRunRefused::class);

    // Source: PYR-OT-01, "A kind with no minutes pays 0". Characterisation, no register rule: it
    // pays 0 without looking up the rates, so no rate in force is no error.
    expect($calc->calculate(880_000, 22, 8, 0, 'normal', null, $before))->toBe(0)
        ->and($calc->calculate(880_000, 22, 8, -1, 'normal', null, $before))->toBe(0);
});

test('one minute, one working day and a one-hour day all pay', function () {
    $calc = app(OvertimeCalculator::class);

    // Source: PYR-OT-01, round(basic x minutes x multiplier / (days x hours x 60)), normal 1.5.
    // 1 minute: 880,000 x 1 x 1.5 / (22 x 8 x 60) = 1,320,000 / 10,560 = 125.
    expect($calc->calculate(880_000, 22, 8, 1))->toBe(125);
    // 1 working day: 880,000 x 60 x 1.5 / (1 x 8 x 60) = 79,200,000 / 480 = 165,000.
    expect($calc->calculate(880_000, 1, 8, 60))->toBe(165_000);
    // A 1-hour day: 880,000 x 60 x 1.5 / (22 x 1 x 60) = 79,200,000 / 1,320 = 60,000.
    expect($calc->calculate(880_000, 22, 1, 60))->toBe(60_000);
});

test('zero working days or zero hours pay 0 and do not divide by zero', function () {
    $calc = app(OvertimeCalculator::class);

    // Characterisation, no register rule: the register states no figure for a 0-day or 0-hour month.
    expect($calc->calculate(880_000, 0, 8, 60))->toBe(0)
        ->and($calc->calculate(880_000, 22, 0, 60))->toBe(0)
        ->and($calc->calculate(880_000, -1, 8, 60))->toBe(0)
        ->and($calc->calculate(880_000, 22, -1, 60))->toBe(0);
});
