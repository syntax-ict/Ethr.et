<?php

declare(strict_types=1);

use App\Enums\LeaveStatus;
use App\Enums\UserRole;
use App\Models\Employee;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\PayrollEntry;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Payroll\PayrollEngine;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/*
 * Sick leave in probation (LVR-SICK-11, ruled by the owner through the development session on
 * 2026-12-01; no counsel or accountant has signed). With the organisation's setting on, a sick
 * request inside probation is tagged `probation_sick`: it is unpaid, and it neither opens nor
 * counts in an Art. 85 period. Probation ends at the earlier of the 60th working day and the
 * person's probation date; the days reach payroll as a group withheld in full, over the working
 * days of the month, rounded once with the rest of the sick step.
 *
 * Hired Mon 2027-01-04 (checked with `date`), Monday to Friday, no holiday: the 60th working day
 * is Fri 2027-03-26, and the probation date 2027-04-30 is later.
 */

function probationSetup(bool $settingOn = true): array
{
    $tenant = createTenant([
        'settings' => $settingOn ? ['sick_leave_probation_unpaid' => true, 'sick_leave_probation_unpaid_from' => '2027-01-01'] : [],
    ]);
    $employee = Employee::factory()->create([
        'tenant_id' => $tenant->id, 'salary_cents' => 1_000_000, 'hire_date' => '2027-01-04', 'status' => 'probation',
        'probation_end_date' => '2027-04-30',
    ]);
    $sick = LeaveType::factory()->create([
        'tenant_id' => $tenant->id, 'code' => 'sick', 'is_paid' => true, 'default_days' => 30, 'follows_art85' => true, 'min_notice_days' => 0,
    ]);

    return [$tenant, $employee, $sick];
}

function probationLeave(object $tenant, Employee $employee, LeaveType $type, string $from, string $to, int $days, ?string $tag): LeaveRequest
{
    return LeaveRequest::factory()->create([
        'tenant_id' => $tenant->id, 'employee_id' => $employee->id, 'leave_type_id' => $type->id,
        'start_date' => $from, 'end_date' => $to, 'days' => $days, 'status' => LeaveStatus::APPROVED, 'statutory_tag' => $tag,
    ]);
}

it('turns the setting on with a start date, and off with none', function () {
    $tenant = createTenant();
    $admin = createUser(['role' => UserRole::TENANT_ADMIN], $tenant);
    test()->travelTo(Carbon::parse('2027-02-01 09:00', 'UTC'));
    $url = "http://{$tenant->subdomain}.ethr.test/api/v1/settings";

    test()->actingAs($admin)->getJson($url)->assertOk()
        ->assertJsonPath('leave.sick_probation_unpaid', false)
        ->assertJsonPath('leave.sick_probation_unpaid_from', null);

    test()->actingAs($admin)->putJson($url, ['settings' => ['sick_leave_probation_unpaid' => true]])->assertOk();
    test()->actingAs($admin)->getJson($url)->assertOk()
        ->assertJsonPath('leave.sick_probation_unpaid', true)
        ->assertJsonPath('leave.sick_probation_unpaid_from', '2027-02-01');

    // Saving it on again does not move the date: days approved since then stay paid.
    test()->travelTo(Carbon::parse('2027-02-15 09:00', 'UTC'));
    test()->actingAs($admin)->putJson($url, ['settings' => ['sick_leave_probation_unpaid' => true]])->assertOk();
    test()->actingAs($admin)->getJson($url)->assertJsonPath('leave.sick_probation_unpaid_from', '2027-02-01');

    test()->actingAs($admin)->putJson($url, ['settings' => ['sick_leave_probation_unpaid' => false]])->assertOk();
    test()->actingAs($admin)->getJson($url)->assertOk()
        ->assertJsonPath('leave.sick_probation_unpaid', false)
        ->assertJsonPath('leave.sick_probation_unpaid_from', null);
});

it('refuses a start date for the setting that is not the organisation own', function () {
    $tenant = createTenant();
    $admin = createUser(['role' => UserRole::TENANT_ADMIN], $tenant);

    test()->actingAs($admin)
        ->putJson("http://{$tenant->subdomain}.ethr.test/api/v1/settings", ['settings' => ['sick_leave_probation_unpaid_from' => '2020-01-01']])
        ->assertUnprocessable();
});

it('withholds five probation days over the working days of the month, rounded once', function () {
    [$tenant, $employee, $sick] = probationSetup();
    $finance = createUser(['role' => UserRole::FINANCE_ADMIN], $tenant);
    probationLeave($tenant, $employee, $sick, '2027-03-01', '2027-03-05', 5, 'probation_sick');
    $engine = app(PayrollEngine::class);

    $run = $engine->process($tenant->id, Carbon::parse('2027-03-01'), Carbon::parse('2027-03-31'), $finance->id)->run;
    $entry = PayrollEntry::where('payroll_run_id', $run->id)->firstOrFail();
    $step = collect($entry->calculation_log['steps'])->firstWhere('step', 'sick_leave');

    // 1,000,000 x 5,000 / 22,000 = 227,272.7, so 227,273.
    expect($step['deduction_cents'])->toBe(227273)
        ->and($step['probation_days'])->toBe(5)
        ->and($step['half_pay_days'])->toEqual(0.0)
        ->and($step['unpaid_days'])->toEqual(0.0)
        ->and($step['groups'])->toHaveCount(1)
        ->and($step['groups'][0]['rule'])->toBe('probation')
        ->and($step['groups'][0]['probation_days'])->toBe(5)
        ->and($step['groups'][0]['month_days'])->toBe(22)
        ->and($step['groups'][0]['thousandths'])->toBe(5000)
        ->and($entry->basic_salary_cents)->toBe(1_000_000 - 227273);
    // Probation days neither open a period nor count in one.
    expect(DB::table('sick_leave_periods')->where('tenant_id', $tenant->id)->count())->toBe(0);
});

it('does not count probation days towards the half pay of a later period', function () {
    [$tenant, $employee, $sick] = probationSetup();
    $finance = createUser(['role' => UserRole::FINANCE_ADMIN], $tenant);
    // 3 probation days, then an ordinary period from Mon 2027-03-29 whose first day is full pay.
    probationLeave($tenant, $employee, $sick, '2027-03-01', '2027-03-03', 3, 'probation_sick');
    probationLeave($tenant, $employee, $sick, '2027-03-29', '2027-03-31', 3, null);
    $engine = app(PayrollEngine::class);

    $run = $engine->process($tenant->id, Carbon::parse('2027-03-01'), Carbon::parse('2027-03-31'), $finance->id)->run;
    $step = collect(PayrollEntry::where('payroll_run_id', $run->id)->firstOrFail()->calculation_log['steps'])->firstWhere('step', 'sick_leave');

    expect($step['deduction_cents'])->toBe(136364)
        ->and($step['probation_days'])->toBe(3)
        ->and($step['half_pay_days'])->toEqual(0.0)
        ->and(DB::table('sick_leave_periods')->where('tenant_id', $tenant->id)->count())->toBe(1);
});

it('approves a run with probation days: the check recomputes what it logged', function () {
    [$tenant, $employee, $sick] = probationSetup();
    $finance = createUser(['role' => UserRole::FINANCE_ADMIN], $tenant);
    probationLeave($tenant, $employee, $sick, '2027-03-01', '2027-03-05', 5, 'probation_sick');
    $engine = app(PayrollEngine::class);
    $run = $engine->process($tenant->id, Carbon::parse('2027-03-01'), Carbon::parse('2027-03-31'), $finance->id)->run;

    $approved = $engine->approve($run->refresh(), $finance->id);

    expect($approved->status)->toBe('approved');
});

it('refuses a probation date before the hire date when an employee is changed', function () {
    [$tenant, $employee] = probationSetup();
    $hr = createUser(['role' => UserRole::HR_ADMIN], $tenant);

    test()->actingAs($hr)
        ->putJson("http://{$tenant->subdomain}.ethr.test/api/v1/employees/{$employee->public_id}", ['probation_end_date' => '2027-01-03'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['probation_end_date']);

    test()->actingAs($hr)
        ->putJson("http://{$tenant->subdomain}.ethr.test/api/v1/employees/{$employee->public_id}", ['probation_end_date' => '2027-05-03'])
        ->assertOk();
});

it('tells the approver when a person on probation has no probation date', function () {
    [$tenant, $employee, $sick] = probationSetup();
    $employee->update(['probation_end_date' => null]);
    $person = createUser(['role' => UserRole::EMPLOYEE, 'employee_id' => $employee->id], $tenant);
    test()->travelTo(Carbon::parse('2027-02-01 09:00', 'UTC'));

    test()->actingAs($person)
        ->postJson("http://{$tenant->subdomain}.ethr.test/api/v1/leave/request", [
            'leave_type_public_id' => $sick->public_id,
            'start_date' => '2027-02-01',
            'end_date' => '2027-02-05',
            'reason' => 'Flu',
        ])
        ->assertCreated()
        ->assertJsonPath('probation_unknown', true)
        ->assertJsonPath('statutory_tag', null);
});

/*
 * Review fixes (2026-12-02): probation is judged again at approval, a confirmed person is never
 * in probation, calendar-day probation days are over 31, the start date is the server's.
 */

function probationApi(object $tenant, string $path): string
{
    return "http://{$tenant->subdomain}.ethr.test/api/v1/{$path}";
}

function probationFile(object $tenant, Employee $employee, LeaveType $type, string $from, string $to, ?User $by = null): string
{
    return test()->actingAs($by ?? createUser(['role' => UserRole::HR_ADMIN], $tenant))
        ->postJson(probationApi($tenant, 'leave/request'), [
            'leave_type_public_id' => $type->public_id, 'employee_public_id' => $employee->public_id,
            'start_date' => $from, 'end_date' => $to, 'reason' => 'Flu',
        ])->assertCreated()->json('public_id');
}

function probationSwitch(object $tenant, User $admin, bool $on): void
{
    test()->actingAs($admin)->putJson(probationApi($tenant, 'settings'), ['settings' => ['sick_leave_probation_unpaid' => $on]])->assertOk();
}

it('approves a request untagged when the probation date was moved before its days', function () {
    [$tenant, $employee, $sick] = probationSetup();
    $hr2 = createUser(['role' => UserRole::HR_ADMIN], $tenant);
    test()->travelTo(Carbon::parse('2027-02-01 09:00', 'UTC'));
    $id = probationFile($tenant, $employee, $sick, '2027-03-10', '2027-03-12');
    expect(LeaveRequest::where('public_id', $id)->value('statutory_tag'))->toBe('probation_sick');

    $employee->update(['probation_end_date' => '2027-03-05']);
    test()->actingAs($hr2)->putJson(probationApi($tenant, "leave/{$id}/approve"))->assertOk();

    expect(LeaveRequest::where('public_id', $id)->value('statutory_tag'))->toBeNull();
});

it('approves a request untagged when the setting was switched off and on again after it started', function () {
    [$tenant, $employee, $sick] = probationSetup(false);
    $admin = createUser(['role' => UserRole::TENANT_ADMIN], $tenant);
    $hr2 = createUser(['role' => UserRole::HR_ADMIN], $tenant);
    test()->travelTo(Carbon::parse('2027-02-01 09:00', 'UTC'));
    probationSwitch($tenant, $admin, true);
    test()->travelTo(Carbon::parse('2027-02-10 09:00', 'UTC'));
    $id = probationFile($tenant, $employee, $sick, '2027-02-15', '2027-02-15');
    expect(LeaveRequest::where('public_id', $id)->value('statutory_tag'))->toBe('probation_sick');

    test()->travelTo(Carbon::parse('2027-02-12 09:00', 'UTC'));
    probationSwitch($tenant, $admin, false);
    test()->travelTo(Carbon::parse('2027-02-20 09:00', 'UTC'));
    probationSwitch($tenant, $admin, true);
    test()->actingAs($hr2)->putJson(probationApi($tenant, "leave/{$id}/approve"))->assertOk();

    expect(LeaveRequest::where('public_id', $id)->value('statutory_tag'))->toBeNull();
});

it('approves a request tagged when the setting was switched on after it was filed', function () {
    [$tenant, $employee, $sick] = probationSetup(false);
    $admin = createUser(['role' => UserRole::TENANT_ADMIN], $tenant);
    $hr2 = createUser(['role' => UserRole::HR_ADMIN], $tenant);
    test()->travelTo(Carbon::parse('2027-02-01 09:00', 'UTC'));
    $id = probationFile($tenant, $employee, $sick, '2027-03-01', '2027-03-03');
    expect(LeaveRequest::where('public_id', $id)->value('statutory_tag'))->toBeNull();

    test()->travelTo(Carbon::parse('2027-02-10 09:00', 'UTC'));
    probationSwitch($tenant, $admin, true);
    test()->actingAs($hr2)->putJson(probationApi($tenant, "leave/{$id}/approve"))->assertOk();

    expect(LeaveRequest::where('public_id', $id)->value('statutory_tag'))->toBe('probation_sick');
});

it('never tags a person whose status is confirmed, whatever the dates say', function () {
    [$tenant, $employee, $sick] = probationSetup();
    $employee->update(['status' => 'confirmed']);
    test()->travelTo(Carbon::parse('2027-02-01 09:00', 'UTC'));

    $id = probationFile($tenant, $employee, $sick, '2027-02-01', '2027-02-05');

    expect(LeaveRequest::where('public_id', $id)->value('statutory_tag'))->toBeNull();
});

it('withholds probation days of a type counted in calendar days over 31', function () {
    [$tenant, $employee] = probationSetup();
    $finance = createUser(['role' => UserRole::FINANCE_ADMIN], $tenant);
    $calendar = LeaveType::factory()->create([
        'tenant_id' => $tenant->id, 'code' => 'sick_cal', 'is_paid' => true, 'follows_art85' => true, 'counts_calendar_days' => true,
    ]);
    // Monday 2027-03-01 to Sunday 7 March: seven calendar days, 1,000,000 x 7 / 31 = 225,806.45.
    probationLeave($tenant, $employee, $calendar, '2027-03-01', '2027-03-07', 7, 'probation_sick');

    $run = app(PayrollEngine::class)->process($tenant->id, Carbon::parse('2027-03-01'), Carbon::parse('2027-03-31'), $finance->id)->run;
    $step = collect(PayrollEntry::where('payroll_run_id', $run->id)->firstOrFail()->calculation_log['steps'])->firstWhere('step', 'sick_leave');

    expect($step['deduction_cents'])->toBe(225806)
        ->and($step['probation_days'])->toBe(7)
        ->and($step['groups'][0]['month_days'])->toBe(31);
});

it('ignores a start date a client writes, and stamps the server\'s today', function () {
    $tenant = createTenant();
    $admin = createUser(['role' => UserRole::TENANT_ADMIN], $tenant);
    test()->travelTo(Carbon::parse('2027-02-01 09:00', 'UTC'));
    $url = probationApi($tenant, 'settings');

    test()->actingAs($admin)
        ->putJson($url, ['settings' => ['sick_leave_probation_unpaid' => true, 'sick_leave_probation_unpaid_from' => '2020-01-01']])
        ->assertUnprocessable();
    expect(Tenant::query()->whereKey($tenant->id)->value('settings')['sick_leave_probation_unpaid_from'] ?? null)->toBeNull();

    test()->actingAs($admin)->putJson($url, ['settings' => ['sick_leave_probation_unpaid' => true]])->assertOk();
    test()->actingAs($admin)->getJson($url)->assertJsonPath('leave.sick_probation_unpaid_from', '2027-02-01');
});
