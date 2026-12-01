<?php

declare(strict_types=1);

use App\Models\Employee;
use App\Models\EmployeeContract;
use App\Services\Payroll\PensionCalculator;
use App\Services\Payroll\PensionRuleSnapshot;
use App\Support\SalaryChangeContext;
use Illuminate\Support\Carbon;

/**
 * Direct calls to PensionCalculator::apply() for the floor, the ceiling, the
 * minimum-service rule and the contract-type exemption. Mutation survivors on
 * lines 104, 137 and 157 (docs/audit/BASELINE.md, the section on the 25).
 *
 * Rates are 7% and 11% (PYR-PEN-01, PYR-PEN-02).
 */
function guardsPensionRule(?int $floor = null, ?int $ceiling = null, ?int $minServiceDays = null): PensionRuleSnapshot
{
    return new PensionRuleSnapshot(
        scheme: 'private', employeeRate: 7.0, employerRate: 11.0,
        ceilingCents: $ceiling, floorCents: $floor, base: 'basic',
        exemptNonNationals: false, minServiceDays: $minServiceDays,
        legalReference: 'test', effectiveFrom: '2026-01-01', source: 'platform', rulePublicId: null,
    );
}

function guardsPensionContractEmployee(string $type): Employee
{
    $tenant = createTenant();
    $employee = Employee::factory()->create(['tenant_id' => $tenant->id]);

    SalaryChangeContext::suppressed(fn () => EmployeeContract::factory()->create([
        'tenant_id' => $tenant->id,
        'employee_id' => $employee->id,
        'contract_type' => $type,
        'start_date' => '2026-01-01',
        'end_date' => null,
    ]));

    return $employee;
}

describe('the floor', function () {
    it('raises a positive pensionable amount below the floor to the floor', function () {
        // Source: PYR-PEN-06 (the code supports a floor) and PYR-PEN-05 (each share is the rate of the
        // amount, rounded). Floor 100,000: pensionable 60,000 is held at 100,000;
        // 100,000 x 7% = 7,000 and 100,000 x 11% = 11,000.
        $r = (new PensionCalculator)->apply(guardsPensionRule(floor: 100_000), new Employee, 60_000, 0, Carbon::parse('2026-11-30'));

        expect($r)->toMatchArray(['contributory_cents' => 100_000, 'pensionable_cents' => 60_000, 'employee_cents' => 7_000, 'employer_cents' => 11_000, 'exempt' => false]);
    });

    it('raises a pensionable amount of 1 to the floor', function () {
        // Source: PYR-PEN-06 and PYR-PEN-05, as above: 1 is positive, so it is held at 100,000.
        $r = (new PensionCalculator)->apply(guardsPensionRule(floor: 100_000), new Employee, 1, 0, Carbon::parse('2026-11-30'));

        expect($r)->toMatchArray(['contributory_cents' => 100_000, 'employee_cents' => 7_000, 'employer_cents' => 11_000]);
    });

    it('does not raise a pensionable amount of 0', function () {
        // Characterisation, no register rule: PYR-PEN-06 does not say what a floor does to a person
        // with nothing pensionable. The code leaves 0 at 0, and the shares are 0.
        $r = (new PensionCalculator)->apply(guardsPensionRule(floor: 100_000), new Employee, 0, 0, Carbon::parse('2026-11-30'));

        expect($r)->toMatchArray(['contributory_cents' => 0, 'pensionable_cents' => 0, 'employee_cents' => 0, 'employer_cents' => 0]);
    });

    it('changes nothing with no floor, and nothing at or above the floor', function () {
        // Source: PYR-PEN-06 (no floor in the seeded rules) and PYR-PEN-05.
        // 60,000 x 7% = 4,200; x 11% = 6,600.
        $none = (new PensionCalculator)->apply(guardsPensionRule(), new Employee, 60_000, 0, Carbon::parse('2026-11-30'));
        expect($none)->toMatchArray(['contributory_cents' => 60_000, 'employee_cents' => 4_200, 'employer_cents' => 6_600]);

        // 150,000 x 7% = 10,500; x 11% = 16,500, above a 100,000 floor.
        $above = (new PensionCalculator)->apply(guardsPensionRule(floor: 100_000), new Employee, 150_000, 0, Carbon::parse('2026-11-30'));
        expect($above)->toMatchArray(['contributory_cents' => 150_000, 'employee_cents' => 10_500, 'employer_cents' => 16_500]);

        // Exactly at the floor: 100,000 x 7% = 7,000.
        $at = (new PensionCalculator)->apply(guardsPensionRule(floor: 100_000), new Employee, 100_000, 0, Carbon::parse('2026-11-30'));
        expect($at)->toMatchArray(['contributory_cents' => 100_000, 'employee_cents' => 7_000]);
    });

    it('holds the amount at the ceiling, then raises it to the floor when the floor is higher', function () {
        // Source: PYR-PEN-06 and PYR-PEN-05. Ceiling 50,000: 60,000 is held at 50,000;
        // 50,000 x 7% = 3,500 and x 11% = 5,500.
        $capped = (new PensionCalculator)->apply(guardsPensionRule(ceiling: 50_000), new Employee, 60_000, 0, Carbon::parse('2026-11-30'));
        expect($capped)->toMatchArray(['contributory_cents' => 50_000, 'pensionable_cents' => 60_000, 'employee_cents' => 3_500, 'employer_cents' => 5_500]);

        // Characterisation, no register rule: a floor above the ceiling wins, because the floor is
        // applied after the ceiling. Floor 80,000, ceiling 50,000, pensionable 60,000: 80,000 x 7% = 5,600.
        $both = (new PensionCalculator)->apply(guardsPensionRule(floor: 80_000, ceiling: 50_000), new Employee, 60_000, 0, Carbon::parse('2026-11-30'));
        expect($both)->toMatchArray(['contributory_cents' => 80_000, 'employee_cents' => 5_600]);
    });
});

describe('the minimum period of service', function () {
    it('exempts a person under the minimum, not one at or over it', function () {
        // Source: PYR-PEN-10, the 45-day rule of 1268/2022 Art. 2 when a rule sets it. Days served count
        // the hire day and the period's last day. Period end 2026-11-30: hired 2026-11-21 is 10 days
        // (21 to 30 November); hired 2026-10-17 is 15 + 30 = 45 days; hired 2026-10-18 is 44 days.
        $calc = new PensionCalculator;
        $rule = guardsPensionRule(minServiceDays: 45);
        $end = Carbon::parse('2026-11-30');

        $new = (new Employee)->forceFill(['hire_date' => '2026-11-21']);
        expect($calc->apply($rule, $new, 100_000, 0, $end))->toMatchArray(['exempt' => true, 'exempt_reason' => 'min_service', 'employee_cents' => 0]);

        $day44 = (new Employee)->forceFill(['hire_date' => '2026-10-18']);
        expect($calc->apply($rule, $day44, 100_000, 0, $end)['exempt'])->toBeTrue();

        $day45 = (new Employee)->forceFill(['hire_date' => '2026-10-17']);
        expect($calc->apply($rule, $day45, 100_000, 0, $end))->toMatchArray(['exempt' => false, 'employee_cents' => 7_000]);

        $old = (new Employee)->forceFill(['hire_date' => '2020-01-01']);
        expect($calc->apply($rule, $old, 100_000, 0, $end)['exempt'])->toBeFalse();
    });

    it('does not exempt a person with no hire date', function () {
        // Characterisation, no register rule: PYR-PEN-10 says nothing of a person with no hire date.
        // The code cannot count their service, so it does not exempt them. "Now" is pinned so that a
        // wrongly parsed empty date (which reads as today) would count as 1 day served.
        Carbon::setTestNow('2026-11-30');

        try {
            $r = (new PensionCalculator)->apply(guardsPensionRule(minServiceDays: 45), new Employee, 100_000, 0, Carbon::parse('2026-11-30'));
        } finally {
            Carbon::setTestNow();
        }

        expect($r)->toMatchArray(['exempt' => false, 'exempt_reason' => null, 'employee_cents' => 7_000]);
    });

    it('does not read a hire date when the rule sets no minimum', function () {
        // Source: PYR-PEN-10, "min_service_days is seeded empty": a person hired a day ago pays.
        $new = (new Employee)->forceFill(['hire_date' => '2026-11-29']);
        $r = (new PensionCalculator)->apply(guardsPensionRule(), $new, 100_000, 0, Carbon::parse('2026-11-30'));

        expect($r)->toMatchArray(['exempt' => false, 'employee_cents' => 7_000]);
    });
});

describe('the contract-type exemption', function () {
    it('exempts nobody when applies_to is null or covers every type', function () {
        // Source: PYR-PEN-09, "Every contract type is covered". 100,000 x 7% = 7,000.
        $calc = new PensionCalculator;
        $rule = guardsPensionRule();
        $end = Carbon::parse('2026-11-30');
        $all = ['permanent' => true, 'fixed_term' => true, 'probation' => true, 'casual' => true, 'consultancy' => true];

        $casual = guardsPensionContractEmployee('casual');

        expect($calc->apply($rule, $casual, 100_000, 0, $end, null))->toMatchArray(['exempt' => false, 'employee_cents' => 7_000])
            ->and($calc->apply($rule, $casual, 100_000, 0, $end, $all))->toMatchArray(['exempt' => false, 'employee_cents' => 7_000]);
    });

    it('exempts a person on an excluded contract type and nobody else', function () {
        // Source: PYR-PEN-09, "a type set false would exempt with reason contract_type, and a person
        // with no such contract is covered".
        $calc = new PensionCalculator;
        $rule = guardsPensionRule();
        $end = Carbon::parse('2026-11-30');
        $appliesTo = ['permanent' => true, 'fixed_term' => true, 'probation' => true, 'casual' => false, 'consultancy' => true];

        $casual = guardsPensionContractEmployee('casual');
        expect($calc->apply($rule, $casual, 100_000, 0, $end, $appliesTo))
            ->toMatchArray(['exempt' => true, 'exempt_reason' => 'contract_type', 'employee_cents' => 0, 'employer_cents' => 0]);

        $permanent = guardsPensionContractEmployee('permanent');
        expect($calc->apply($rule, $permanent, 100_000, 0, $end, $appliesTo))->toMatchArray(['exempt' => false, 'employee_cents' => 7_000]);

        $noContract = Employee::factory()->create(['tenant_id' => $casual->tenant_id]);
        expect($calc->apply($rule, $noContract, 100_000, 0, $end, $appliesTo))->toMatchArray(['exempt' => false, 'employee_cents' => 7_000]);

        // The same rule with every type set false exempts the casual and the permanent person alike.
        $none = ['permanent' => false, 'fixed_term' => false, 'probation' => false, 'casual' => false, 'consultancy' => false];
        expect($calc->apply($rule, $casual, 100_000, 0, $end, $none))->toMatchArray(['exempt' => true, 'exempt_reason' => 'contract_type'])
            ->and($calc->apply($rule, $permanent, 100_000, 0, $end, $none))->toMatchArray(['exempt' => true, 'exempt_reason' => 'contract_type']);
    });
});
