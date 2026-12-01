<?php

declare(strict_types=1);

use App\Models\Employee;
use App\Models\PayrollRule;
use App\Services\Payroll\AllowanceService;

// In tests/Feature/Payroll so that phpunit.mutation.xml collects it: the mutation
// workflow's ordinary suite reads this folder, not tests/Feature itself.
// A rule with no figure pays 0, not 1 and not -1 (survivors 2cb73916dff58100,
// 28d27cfc41b3cfeb, 15890c25c4b3b788). Reached through resolve(), the public
// method that calls amountFor().
test('a percentage rule with no usable percent pays 0', function () {
    $tenant = createTenant();
    $employee = Employee::factory()->create(['tenant_id' => $tenant->id]);

    // Characterisation, no register rule: PYR-ALW-02 gives the percentage case only for a percent
    // that is there. With no percent, or one that is not a number, the rule pays 0 and is left off
    // the payslip (PYR-ALW-05, "0 or less is left off").
    PayrollRule::factory()->percentage(10)->create(['tenant_id' => $tenant->id, 'formula' => [], 'sort_order' => 1]);
    PayrollRule::factory()->percentage(10)->create(['tenant_id' => $tenant->id, 'formula' => ['percent' => 'abc'], 'sort_order' => 2]);

    // Basic 8,000.00: a default of 1% would pay 8,000.00 x 1% = 80.00 (8,000 cents).
    $positive = app(AllowanceService::class)->resolve($employee, 800_000);
    expect($positive['items'])->toBe([])->and($positive['total_cents'])->toBe(0);

    // A negative basic is the one input where -1% differs from 0: -800,000 x -1% = 8,000 cents.
    $negative = app(AllowanceService::class)->resolve($employee, -800_000);
    expect($negative['items'])->toBe([])->and($negative['total_cents'])->toBe(0);
});

test('a fixed rule with no amount pays 0', function () {
    $tenant = createTenant();
    $employee = Employee::factory()->create(['tenant_id' => $tenant->id]);

    // Characterisation, no register rule: PYR-ALW-03 gives the fixed case only for an amount that is
    // there. With none the rule pays 0, and is left off the payslip (PYR-ALW-05); a default of 1 would
    // pay 1 cent.
    PayrollRule::factory()->fixed(100)->create(['tenant_id' => $tenant->id, 'formula' => []]);

    $result = app(AllowanceService::class)->resolve($employee, 800_000);

    expect($result['items'])->toBe([])->and($result['total_cents'])->toBe(0);
});

// A rule that comes to 0 is left off, and the rules after it are still applied
// (survivor 6c6dedf598fa18f2, `continue` made `break` on AllowanceService line 63,
// which the mutation run reached once these tests were collected).
test('a rule that pays 0 does not stop the rules after it', function () {
    $tenant = createTenant();
    $employee = Employee::factory()->create(['tenant_id' => $tenant->id]);

    // PYR-ALW-01: every active rule applies. PYR-ALW-05: one that comes to 0 is left off and out of
    // every sum. The first rule, by sort order, has no figure and pays 0 (PYR-ALW-08); the second is a
    // fixed 600.00 (PYR-ALW-03, the whole period employed), so the total is 60,000 cents.
    PayrollRule::factory()->fixed(100)->create(['tenant_id' => $tenant->id, 'formula' => [], 'sort_order' => 1]);
    PayrollRule::factory()->fixed(60_000)->create(['tenant_id' => $tenant->id, 'sort_order' => 2]);

    $result = app(AllowanceService::class)->resolve($employee, 800_000);

    expect($result['items'])->toHaveCount(1)
        ->and($result['items'][0]['amount_cents'])->toBe(60_000)
        ->and($result['total_cents'])->toBe(60_000);
});
