<?php

declare(strict_types=1);

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/*
 * The independent oracle holds its own copy of the date a rule takes effect
 * (fixtures/effective-dates.php), because it may not read the engine. This is the
 * one place the two are set side by side: the fixture's date is the effective date
 * of the engine's locked platform row `attendance.day_reading` (value `day`), and
 * the row before it (`per_record`) ends the day before.
 */
it('has the oracle\'s day reading date equal to the seeded platform row', function () {
    $fixture = (require __DIR__.'/fixtures/effective-dates.php')['attendance.day_reading'];
    $rows = DB::table('statutory_parameters')->whereNull('tenant_id')->where('code', 'attendance.day_reading')->orderBy('effective_from')->get();

    expect($rows)->toHaveCount(2)
        ->and(json_decode((string) $rows[0]->value))->toBe('per_record')
        ->and(json_decode((string) $rows[1]->value))->toBe('day')
        ->and($rows[1]->effective_from)->toBe($fixture)
        ->and($rows[0]->effective_to)->toBe(Carbon::parse($fixture)->subDay()->format('Y-m-d'))
        ->and($rows[1]->effective_to)->toBeNull();
});
