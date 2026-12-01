<?php

declare(strict_types=1);

use App\Support\Cents;

it('rounds an exact half away from zero', function () {
    expect(Cents::mulDiv(5, 1, 2))->toBe(3)
        ->and(Cents::mulDiv(-5, 1, 2))->toBe(-3)
        ->and(Cents::mulDiv(7, 1, 2))->toBe(4)
        ->and(Cents::mulDiv(4, 1, 3))->toBe(1)
        ->and(Cents::mulDiv(5, 1, 3))->toBe(2)
        ->and(Cents::mulDiv(10, 3, -4))->toBe(-8);
});

it('truncates when asked to', function () {
    expect(Cents::mulDivDown(19, 1, 10))->toBe(1)
        ->and(Cents::mulDivDown(-19, 1, 10))->toBe(-1);
});

it('takes a percentage exactly, from a string, a float or an integer', function () {
    expect(Cents::percentOf(1234567, '7.00'))->toBe(86420) // 86,419.69
        ->and(Cents::percentOf(1234567, 7.5))->toBe(92593) // 92,592.525
        ->and(Cents::percentOf(1234567, 11))->toBe(135802) // 135,802.37
        ->and(Cents::percentOf(200001, 15))->toBe(30000)  // 30,000.15
        ->and(Cents::percentOf(100, '12.345'))->toBe(12);
});

it('parses rates into ten-thousandths without a float', function () {
    expect(Cents::scaledRate('7.35'))->toBe(73500)
        ->and(Cents::scaledRate('1.75'))->toBe(17500)
        ->and(Cents::scaledRate(1.333))->toBe(13330)
        ->and(Cents::scaledRate(2))->toBe(20000)
        ->and(Cents::scaledRate('-0.5'))->toBe(-5000);
});

it('agrees with the exact fraction on random inputs', function () {
    mt_srand(20261027);

    for ($i = 0; $i < 2000; $i++) {
        $a = mt_rand(-50_000_000, 50_000_000);
        $num = mt_rand(1, 10_000);
        $den = mt_rand(1, 10_000);
        $r = Cents::mulDiv($a, $num, $den);

        // |r - a·num/den| ≤ 1/2, i.e. |2·r·den − 2·a·num| ≤ den.
        expect(abs(2 * $r * $den - 2 * $a * $num))->toBeLessThanOrEqual($den);
    }
});

it('refuses a product that leaves the integer range instead of becoming a float', function () {
    Cents::mulDiv(PHP_INT_MAX, 2, 3);
})->throws(OverflowException::class);

// Guards on a denominator of 0, 1 and -1 (mutation survivors 156e0228d8c65f50,
// 38ff4c3e8473de3a, 4ee1d3f2d4573a61).
it('refuses a denominator of 0 with its own error, and no other denominator', function () {
    // Source: the method's definition, a x num / den: a division by 0 has no value, so it throws.
    // The message tells the guard from PHP's own intdiv error ("Division by zero").
    expect(fn () => Cents::mulDiv(5, 1, 0))
        ->toThrow(DivisionByZeroError::class, 'Cents::mulDiv by zero');

    // Source: the same definition, worked by hand: 7 x 1 / 1 = 7 and 5 x 1 / -1 = -5 are exact, nothing to round.
    expect(Cents::mulDiv(7, 1, 1))->toBe(7)
        ->and(Cents::mulDiv(5, 1, -1))->toBe(-5);
});

it('gives the right sign and rounds half away from zero for a negative denominator', function () {
    // Source: PYR-ROUND-01 (half away from zero), worked by hand.
    // 5 x 1 / -1 = -5 exactly.
    // 7 x 1 / -2 = -3.5, half away from zero is -4.
    // -7 x 1 / -2 = 3.5, half away from zero is 4.
    // 3 x 1 / -4 = -0.75, rounds to -1; 1 x 1 / -4 = -0.25, rounds to 0.
    expect(Cents::mulDiv(5, 1, -1))->toBe(-5)
        ->and(Cents::mulDiv(7, 1, -2))->toBe(-4)
        ->and(Cents::mulDiv(-7, 1, -2))->toBe(4)
        ->and(Cents::mulDiv(3, 1, -4))->toBe(-1)
        ->and(Cents::mulDiv(1, 1, -4))->toBe(0);
});

// scaledRate: which strings take the exact path (survivors ff158abc61b9a979,
// 387bb53e49305a1b, fbb681cf8ca0ed7b).
it('parses a string rate exactly, where a float would lose a digit', function () {
    // Source: the method's docblock, "parsed without a float when it arrives as a string".
    // By hand: 922,337,203,685 x 10,000 = 9,223,372,036,850,000, plus .4775 x 10,000 = 4,775,
    // so 9,223,372,036,854,775, which is inside the 64-bit range (9,223,372,036,854,775,807).
    // As a float the same rate is 9,223,372,036,854,776 (a double near 9.2e15 is 2 apart).
    expect(Cents::scaledRate('922337203685.4775'))->toBe(9_223_372_036_854_775)
        ->and(Cents::scaledRate(922337203685.4775))->toBe(9_223_372_036_854_776)
        ->and(Cents::scaledRate(' -922337203685.4775 '))->toBe(-9_223_372_036_854_775);
});

it('sends a string the exact pattern rejects through the float path', function () {
    // Characterisation, no register rule: a string with more than four decimals does not match the
    // exact pattern, so it is read as a float and rounded half away from zero to ten-thousandths.
    // By hand: 1.23456 x 10,000 = 12,345.6, which rounds to 12,346; -1.23456 gives -12,346.
    expect(Cents::scaledRate('1.23456'))->toBe(12_346)
        ->and(Cents::scaledRate('-1.23456'))->toBe(-12_346);
});
