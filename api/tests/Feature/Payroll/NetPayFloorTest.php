<?php

declare(strict_types=1);

use App\Enums\UserRole;
use App\Models\AttendanceRecord;
use App\Models\AttendanceSetting;
use App\Models\AuditLog;
use App\Models\Employee;
use App\Models\EmployeeCostSharing;
use App\Models\EmployeeLoan;
use App\Models\PayrollEntry;
use App\Models\PayrollRun;
use App\Models\Shift;
use App\Models\ShiftAssignment;
use App\Models\Tenant;
use App\Services\Payroll\AttendanceInputsCheck;
use App\Services\Payroll\PayrollEngine;
use App\Services\Payroll\PayslipPdfService;
use App\Support\SalaryChangeContext;
use Carbon\Carbon;

/**
 * Net pay is never below 0 (PYR-NET-02, ruled 2026-12-01).
 *
 * Basic 3,000.00 gives tax 150.00 and employee pension 210.00, so net pay can
 * give 2,640.00 to cost sharing and loans together. Cost sharing is taken
 * first, loans are cut first, and what is not taken stays on the balance.
 * The figures are worked by hand in tests/Accuracy/Payroll/cases/floor.php;
 * these tests are about what the golden cases cannot see: preview and run,
 * approval and void, the log, the pre-approval list, the payslip and the
 * counterfactual.
 */
function npfEmployee(Tenant $tenant, array $loan = [], ?array $costSharing = null, int $salary = 300000): Employee
{
    $employee = Employee::factory()->create([
        'tenant_id' => $tenant->id,
        'salary_cents' => $salary,
        'hire_date' => '2020-01-01',
    ]);

    EmployeeLoan::factory()->create([
        'tenant_id' => $tenant->id,
        'employee_id' => $employee->id,
        'amount_cents' => 1000000,
        'remaining_cents' => 1000000,
        'monthly_deduction_cents' => 300000,
        'status' => 'active',
        ...$loan,
    ]);

    if ($costSharing !== null) {
        EmployeeCostSharing::factory()->create([
            'tenant_id' => $tenant->id,
            'employee_id' => $employee->id,
            'deduction_rate_percent' => 10,
            'total_obligation_cents' => 1000000,
            'outstanding_cents' => 1000000,
            ...$costSharing,
        ]);
    }

    return $employee;
}

function npfRun(Tenant $tenant, int $userId): PayrollRun
{
    return app(PayrollEngine::class)->process($tenant->id, Carbon::parse('2026-06-01'), Carbon::parse('2026-06-30'), $userId)->run;
}

function npfUrl(Tenant $tenant, string $path): string
{
    return "http://{$tenant->subdomain}.ethr.test/api/v1/payroll/runs/{$path}";
}

function npfStep(PayrollEntry $entry, string $name): array
{
    return collect($entry->calculation_log['steps'])->firstWhere('step', $name) ?? [];
}

test('a loan larger than what net can give is taken to net 0 and the rest stays on the balance', function () {
    $tenant = createTenant();
    $user = actingAsUser(['role' => UserRole::TENANT_ADMIN], $tenant);
    $employee = npfEmployee($tenant);

    $entry = PayrollEntry::where('payroll_run_id', npfRun($tenant, $user->id)->id)->sole();

    expect($entry->net_cents)->toBe(0)
        ->and($entry->other_deductions_cents)->toBe(264000)
        ->and($entry->income_tax_cents)->toBe(15000)
        ->and($entry->employee_pension_cents)->toBe(21000);

    $loans = npfStep($entry, 'loan_deductions');
    expect($loans['loan_deduction_cents'])->toBe(264000)
        ->and($loans['not_taken_cents'])->toBe(36000)
        ->and($loans['not_taken_reason'])->toBe('net_pay_floor')
        ->and($loans['loans'][0])->toMatchArray([
            'due_cents' => 300000,
            'deduction_cents' => 264000,
            'not_taken_cents' => 36000,
            'remaining_after_cents' => 736000,
        ])
        ->and($entry->calculation_log['version'])->toBe('1.14')
        ->and($entry->calculation_log['deduction_rounding'])->toBe('once_from_monthly')
        ->and(npfStep($entry, 'net_calculation')['not_taken_cents'])->toBe(36000)
        ->and(EmployeeLoan::where('employee_id', $employee->id)->sole()->remaining_cents)->toBe(1000000);
});

test('a loan that fits is taken whole and logs nothing as not taken', function () {
    $tenant = createTenant();
    $user = actingAsUser(['role' => UserRole::TENANT_ADMIN], $tenant);
    npfEmployee($tenant, ['monthly_deduction_cents' => 100000]);

    $entry = PayrollEntry::where('payroll_run_id', npfRun($tenant, $user->id)->id)->sole();

    expect($entry->net_cents)->toBe(164000)
        ->and(npfStep($entry, 'loan_deductions')['not_taken_cents'])->toBe(0)
        ->and(npfStep($entry, 'loan_deductions')['not_taken_reason'])->toBeNull()
        ->and(npfStep($entry, 'cost_sharing')['not_taken_reason'])->toBeNull();
});

test('cost sharing is taken before loans, and loans give way first', function () {
    $tenant = createTenant();
    $user = actingAsUser(['role' => UserRole::TENANT_ADMIN], $tenant);
    npfEmployee($tenant, [], ['deduction_rate_percent' => 10]);

    $entry = PayrollEntry::where('payroll_run_id', npfRun($tenant, $user->id)->id)->sole();

    expect(npfStep($entry, 'cost_sharing')['cost_sharing_cents'])->toBe(30000)
        ->and(npfStep($entry, 'loan_deductions')['loan_deduction_cents'])->toBe(234000)
        ->and($entry->net_cents)->toBe(0);
});

test('cost sharing is cut once the loans are at 0, and says why', function () {
    $tenant = createTenant();
    $user = actingAsUser(['role' => UserRole::TENANT_ADMIN], $tenant);
    npfEmployee($tenant, ['monthly_deduction_cents' => 50000], ['deduction_rate_percent' => 95, 'outstanding_cents' => 400000, 'total_obligation_cents' => 400000]);

    $entry = PayrollEntry::where('payroll_run_id', npfRun($tenant, $user->id)->id)->sole();
    $share = npfStep($entry, 'cost_sharing');

    expect($share['due_cents'])->toBe(285000)
        ->and($share['cost_sharing_cents'])->toBe(264000)
        ->and($share['not_taken_cents'])->toBe(21000)
        ->and($share['not_taken_reason'])->toBe('net_pay_floor')
        ->and($share['outstanding_after_cents'])->toBe(136000)
        ->and(npfStep($entry, 'loan_deductions')['loan_deduction_cents'])->toBe(0)
        ->and($entry->net_cents)->toBe(0);
});

test('a preview and a run give the same figures to the cent', function () {
    $tenant = createTenant();
    $user = actingAsUser(['role' => UserRole::TENANT_ADMIN], $tenant);
    npfEmployee($tenant, [], ['deduction_rate_percent' => 10]);

    $preview = app(PayrollEngine::class)->preview($tenant->id, Carbon::parse('2026-06-01'), Carbon::parse('2026-06-30'))['entries'][0]['attributes'];
    $entry = PayrollEntry::where('payroll_run_id', npfRun($tenant, $user->id)->id)->sole();

    foreach (['gross_cents', 'income_tax_cents', 'employee_pension_cents', 'other_deductions_cents', 'net_cents'] as $column) {
        expect($preview[$column])->toBe($entry->{$column}, $column);
    }
    expect($preview['calculation_log']['steps'][array_search('loan_deductions', array_column($preview['calculation_log']['steps'], 'step'), true)]['loans'][0]['deduction_cents'])
        ->toBe(npfStep($entry, 'loan_deductions')['loans'][0]['deduction_cents']);
});

test('approval repays exactly what the payslip took and a void restores exactly that', function () {
    $tenant = createTenant();
    $user = actingAsUser(['role' => UserRole::TENANT_ADMIN], $tenant);
    $employee = npfEmployee($tenant, [], ['deduction_rate_percent' => 10]);

    $run = npfRun($tenant, $user->id);
    test()->putJson(npfUrl($tenant, "{$run->public_id}/approve"))->assertOk();

    expect(EmployeeLoan::where('employee_id', $employee->id)->sole()->remaining_cents)->toBe(1000000 - 234000)
        ->and(EmployeeCostSharing::where('employee_id', $employee->id)->sole()->outstanding_cents)->toBe(1000000 - 30000);

    test()->postJson(npfUrl($tenant, "{$run->public_id}/void"), ['reason' => 'Wrong figure'])->assertOk();

    expect(EmployeeLoan::where('employee_id', $employee->id)->sole()->remaining_cents)->toBe(1000000)
        ->and(EmployeeCostSharing::where('employee_id', $employee->id)->sole()->outstanding_cents)->toBe(1000000)
        ->and(AuditLog::where('action', 'payroll.balances_reversed')->exists())->toBeTrue();
});

test('the register lists who was not taken in full, and approval is not blocked', function () {
    $tenant = createTenant();
    $user = actingAsUser(['role' => UserRole::TENANT_ADMIN], $tenant);
    $employee = npfEmployee($tenant);

    $run = npfRun($tenant, $user->id);

    test()->getJson(npfUrl($tenant, "{$run->public_id}/register"))
        ->assertOk()
        ->assertJsonPath('deductions_not_taken.count', 1)
        ->assertJsonPath('deductions_not_taken.total_cents', 36000)
        ->assertJsonPath('deductions_not_taken.employees.0.employee_public_id', $employee->public_id)
        ->assertJsonPath('deductions_not_taken.employees.0.loan_cents', 36000)
        ->assertJsonPath('deductions_not_taken.employees.0.cost_sharing_cents', 0);

    test()->putJson(npfUrl($tenant, "{$run->public_id}/approve"))->assertOk();
});

test('a person with nothing left to take lists nothing', function () {
    $tenant = createTenant();
    $user = actingAsUser(['role' => UserRole::TENANT_ADMIN], $tenant);
    npfEmployee($tenant, ['monthly_deduction_cents' => 100000]);

    $run = npfRun($tenant, $user->id);

    test()->getJson(npfUrl($tenant, "{$run->public_id}/register"))
        ->assertOk()
        ->assertJsonPath('deductions_not_taken.count', 0)
        ->assertJsonPath('deductions_not_taken.total_cents', 0);
});

test('the payslip says what was not taken and why', function () {
    $tenant = createTenant();
    $user = actingAsUser(['role' => UserRole::TENANT_ADMIN], $tenant);
    npfEmployee($tenant);
    $entry = PayrollEntry::where('payroll_run_id', npfRun($tenant, $user->id)->id)->sole();

    $service = app(PayslipPdfService::class);
    $data = $service->data($entry);

    expect($data['not_taken_lines'])->toHaveCount(1)
        ->and($data['not_taken_lines'][0]['amount_cents'])->toBe(36000)
        ->and($data['not_taken_lines'][0]['label'])->toContain('not deducted')
        ->and($data['net_cents'])->toBe(0)
        ->and($service->generate($entry))->toStartWith('%PDF');
});

test('the counterfactual applies the floor to the logged loan too', function () {
    $tenant = createTenant();
    $user = actingAsUser(['role' => UserRole::TENANT_ADMIN], $tenant);
    $employee = npfEmployee($tenant);
    $entry = PayrollEntry::where('payroll_run_id', npfRun($tenant, $user->id)->id)->sole();

    // Left on 2 June: gross 300,000 x 2 / 30 = 20,000, no tax, pension 1,400, so the logged 264,000 loan can take 18,600.
    $employee->update(['status' => 'resigned', 'termination_date' => '2026-06-02']);
    $result = app(PayrollEngine::class)->counterfactual($entry->fresh());

    expect($result['paid']['net_cents'])->toBe(0)
        ->and($result['due']['gross_cents'])->toBe(20000)
        ->and($result['due']['net_cents'])->toBe(0);
});

/*
 * The two tests below are what tell the amount TAKEN from the amount DUE in
 * counterfactual(): the lateness cap reads what was due (taken plus not taken),
 * the deduction line and the floor read what was taken. The test above cannot
 * tell them apart (no lateness, no raise).
 */
test('the pay-difference replay keeps the lateness ceiling on the loan amount due', function () {
    $tenant = createTenant(['timezone' => 'Africa/Addis_Ababa']);
    $user = actingAsUser(['role' => UserRole::FINANCE_ADMIN], $tenant);
    AttendanceSetting::create([
        ...AttendanceSetting::defaults(),
        'tenant_id' => $tenant->id,
        'lateness_deduction_enabled' => true,
        'lateness_deduction_basis' => 'floor test',
    ]);
    $employee = Employee::factory()->create([
        'tenant_id' => $tenant->id, 'salary_cents' => 1000000, 'hire_date' => '2026-10-29',
    ]);
    EmployeeLoan::factory()->create([
        'tenant_id' => $tenant->id, 'employee_id' => $employee->id, 'amount_cents' => 1000000,
        'remaining_cents' => 1000000, 'monthly_deduction_cents' => 300000, 'status' => 'active',
    ]);
    $shift = Shift::factory()->create([
        'tenant_id' => $tenant->id, 'start_time' => '08:30', 'end_time' => '17:30', 'grace_minutes' => 15, 'working_days' => '1,2,3,4,5',
    ]);
    ShiftAssignment::factory()->create([
        'tenant_id' => $tenant->id, 'shift_id' => $shift->id, 'assignable_type' => Employee::class,
        'assignable_id' => $employee->id, 'effective_from' => '2020-01-01',
    ]);
    AttendanceRecord::factory()->checkInOnly()->create([
        'tenant_id' => $tenant->id, 'employee_id' => $employee->id, 'shift_id' => $shift->id, 'date' => '2026-10-01',
        'check_in' => Carbon::parse('2026-10-01 09:30', 'Africa/Addis_Ababa')->utc(),
        'metadata' => ['pay_deduct_minutes' => 600],
    ]);

    $run = app(PayrollEngine::class)->process($tenant->id, Carbon::parse('2026-10-01'), Carbon::parse('2026-10-31'), $user->id)->run;
    $entry = PayrollEntry::where('payroll_run_id', $run->id)->sole();

    // Hired 29 October: 3 of 31 days, basic 1,000,000 x 3 / 31 = 96,774.
    // Lateness 600 x 1,000,000 / 10,560 = 56,818; ceiling intdiv(1,000,000, 3) = 333,333;
    // loan DUE 300,000, so the cap is 33,333 and lateness 33,333; basic and gross 96,774 - 33,333 = 63,441.
    // Pension 63,441 x 7 / 100 = 4,441 (rounded); tax 0. Room 63,441 - 4,441 = 59,000: the loan TAKES 59,000, 241,000 not taken.
    $late = npfStep($entry, 'lateness');
    expect($late['cap_cents'])->toBe(33333)
        ->and($late['deduction_cents'])->toBe(33333)
        ->and((int) $entry->gross_cents)->toBe(63441)
        ->and((int) $entry->employee_pension_cents)->toBe(4441)
        ->and(npfStep($entry, 'loan_deductions')['loan_deduction_cents'])->toBe(59000)
        ->and(npfStep($entry, 'loan_deductions')['not_taken_cents'])->toBe(241000)
        ->and((int) $entry->net_cents)->toBe(0);

    // The replay of the paid side must give the stored entry back. Reading the 59,000 TAKEN into the
    // cap would make it 333,333 - 59,000 = 274,333 and the lateness 56,818, gross 39,956.
    $result = app(PayrollEngine::class)->counterfactual($entry->fresh());

    expect($result['paid']['gross_cents'])->toBe(63441)
        ->and($result['paid']['employee_pension_cents'])->toBe(4441)
        ->and($result['paid']['net_cents'])->toBe(0)
        ->and($result['due']['gross_cents'])->toBe(63441);
});

test('the pay-difference replay after a raise takes the loan taken, not the instalment', function () {
    $tenant = createTenant();
    $user = actingAsUser(['role' => UserRole::TENANT_ADMIN], $tenant);
    $employee = npfEmployee($tenant);
    $entry = PayrollEntry::where('payroll_run_id', npfRun($tenant, $user->id)->id)->sole();

    // Paid: basic 300,000, tax 15,000, pension 21,000, room 264,000, loan taken 264,000 (36,000 not taken), net 0.
    // Raised to 400,000, due side: tax 400,000 x 15 / 100 - 30,000 = 30,000, pension 28,000, room 342,000.
    // The loan line stays the 264,000 taken (a pay difference moves no balance), so net 342,000 - 264,000 = 78,000.
    // Feeding the 300,000 due into the line would give 42,000 and charge the person twice.
    SalaryChangeContext::during('2026-06-01', 'edit', null, fn () => $employee->fresh()->update(['salary_cents' => 400000]));
    $result = app(PayrollEngine::class)->counterfactual($entry->fresh());

    expect($result['paid']['net_cents'])->toBe(0)
        ->and($result['due']['gross_cents'])->toBe(400000)
        ->and($result['due']['income_tax_cents'])->toBe(30000)
        ->and($result['due']['employee_pension_cents'])->toBe(28000)
        ->and($result['due']['net_cents'])->toBe(78000);
});

test('one more decided late minute after processing is not a change when the deduction is held at the basic left', function () {
    // GP-LATE-012 shape: the deduction is held by limited_to_basic_left with capped false, so pay cannot move.
    $check = app(AttendanceInputsCheck::class);
    $figures = new ReflectionMethod($check, 'loggedFigures');
    $differs = new ReflectionMethod($check, 'differs');
    $log = fn (int $minutes, bool $capped, bool $limited): array => ['steps' => [[
        'step' => 'lateness', 'deducted_minutes' => $minutes, 'capped' => $capped, 'limited_to_basic_left' => $limited,
    ]]];
    $then = $figures->invoke($check, $log(400, false, true));

    expect($differs->invoke($check, $then, $figures->invoke($check, $log(401, false, true))))->toBeFalse()
        ->and($differs->invoke($check, $then, $figures->invoke($check, $log(399, false, true))))->toBeTrue();

    $free = $figures->invoke($check, $log(400, false, false));
    expect($differs->invoke($check, $free, $figures->invoke($check, $log(401, false, false))))->toBeTrue();
});

test('a loan with no start date is ordered by the day it was recorded, then by id', function () {
    // The column is NOT NULL, so this is the ordering rule on models, not a stored row.
    $loan = function (int $id, ?string $start, string $recorded): EmployeeLoan {
        $made = new EmployeeLoan;
        $made->id = $id;
        $made->start_date = $start;
        $made->created_at = Carbon::parse($recorded.' 10:00');

        return $made;
    };
    $key = PayrollEngine::loanOrderKey(...);
    $dated = $loan(1, '2026-06-01', '2026-01-01');
    $undatedNewest = $loan(2, null, '2026-09-01');
    $undatedOldest = $loan(3, null, '2025-01-01');

    // Ordered oldest first: the one recorded 2025-01-01, the dated 2026-06-01, the one recorded 2026-09-01 (cut first).
    $order = collect([$undatedNewest, $dated, $undatedOldest])->sort(fn ($a, $b) => $key($a) <=> $key($b))->pluck('id')->all();
    expect($order)->toBe([3, 1, 2])
        ->and($key($loan(5, null, '2026-09-01')) <=> $key($loan(4, null, '2026-09-01')))->toBe(1);
});
