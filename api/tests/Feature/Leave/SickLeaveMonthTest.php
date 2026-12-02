<?php

declare(strict_types=1);

use App\Enums\LeaveStatus;
use App\Enums\UserRole;
use App\Models\Employee;
use App\Models\LeaveBalance;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\PayrollEntry;
use App\Models\Shift;
use App\Models\ShiftAssignment;
use App\Models\Tenant;
use App\Services\Leave\LeaveYear;
use App\Services\Payroll\PayrollEngine;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/*
 * What a month of Art. 85 sick leave is (LVR-SICK-07, ruled by the owner through the
 * development session on 2026-12-01; no counsel or accountant has signed).
 *
 * A month is M = max(working days per month, ceil(13 x S / 12)), S the days the person is
 * scheduled in the 28 days from the period's first day, for a period that starts on or after
 * 2027-01-01. It is stored per period, once. These are the behaviours the golden cases do not
 * reach: the stored row, the request check, the card, the payslip and its log.
 *
 * March 2027 starts on a Monday and February 2027 too (checked with `date`). A six-day worker
 * works Monday to Saturday, so a period from Mon 2027-02-01 has S = 24 and M = 26.
 */

function sickMonthSetup(bool $sixDay = true): array
{
    $tenant = createTenant();
    $employee = Employee::factory()->create([
        'tenant_id' => $tenant->id, 'salary_cents' => 1_000_000, 'hire_date' => '2020-01-01', 'status' => 'confirmed',
    ]);
    $sick = LeaveType::factory()->create([
        'tenant_id' => $tenant->id, 'code' => 'sick', 'is_paid' => true, 'default_days' => 30, 'follows_art85' => true,
    ]);

    if ($sixDay) {
        $shift = Shift::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Six days', 'working_days' => '1,2,3,4,5,6']);
        ShiftAssignment::factory()->create([
            'tenant_id' => $tenant->id, 'assignable_type' => Employee::class, 'assignable_id' => $employee->id,
            'shift_id' => $shift->id, 'effective_from' => '2024-01-01', 'effective_to' => null,
        ]);
    }

    return [$tenant, $employee, $sick];
}

function sickMonthLeave(Tenant $tenant, Employee $employee, LeaveType $type, string $from, string $to, int $days, LeaveStatus $status = LeaveStatus::APPROVED): LeaveRequest
{
    return LeaveRequest::factory()->create([
        'tenant_id' => $tenant->id, 'employee_id' => $employee->id, 'leave_type_id' => $type->id,
        'start_date' => $from, 'end_date' => $to, 'days' => $days, 'status' => $status,
    ]);
}

function sickMonthCard(Tenant $tenant, Employee $employee, LeaveType $type): array
{
    // The balance list holds the types a person has a row for.
    LeaveBalance::factory()->create([
        'tenant_id' => $tenant->id, 'employee_id' => $employee->id, 'leave_type_id' => $type->id,
        'year' => LeaveYear::forTenantId($tenant->id)->current(), 'entitled_days' => 30, 'carried_days' => 0, 'used_days' => 0, 'pending_days' => 0,
    ]);
    $person = createUser(['role' => UserRole::EMPLOYEE, 'employee_id' => $employee->id], $tenant);

    return collect(test()->actingAs($person)
        ->getJson("http://{$tenant->subdomain}.ethr.test/api/v1/leave/balance")
        ->assertOk()
        ->json())->keyBy('leave_type_public_id')[$type->public_id]['sick_leave'];
}

function sickMonthRows(Tenant $tenant, Employee $employee): array
{
    return DB::table('sick_leave_periods')->where('tenant_id', $tenant->id)->where('employee_id', $employee->id)->get()->map(fn ($r) => (array) $r)->all();
}

it('shows a six-day worker a month of 26 days on the leave card', function () {
    [$tenant, $employee, $sick] = sickMonthSetup();
    test()->travelTo(Carbon::parse('2027-03-15 10:00', 'Africa/Addis_Ababa'));
    sickMonthLeave($tenant, $employee, $sick, '2027-03-01', '2027-03-13', 12);

    $card = sickMonthCard($tenant, $employee, $sick);

    expect($card['month_days'])->toBe(26)
        ->and($card['days_allowed'])->toBe(156)
        ->and($card['days_taken'])->toBe(12)
        ->and($card['period_start'])->toBe('2027-03-01')
        ->and($card['next_tier'])->toBe('full');
});

it('stores the month of a period when its first request is approved, and not again for the next', function () {
    [$tenant, $employee, $sick] = sickMonthSetup();
    $hr = createUser(['role' => UserRole::HR_ADMIN], $tenant);
    $first = sickMonthLeave($tenant, $employee, $sick, '2027-03-01', '2027-03-13', 12, LeaveStatus::PENDING);
    $second = sickMonthLeave($tenant, $employee, $sick, '2027-04-05', '2027-04-09', 5, LeaveStatus::PENDING);

    test()->actingAs($hr)->putJson("http://{$tenant->subdomain}.ethr.test/api/v1/leave/{$first->public_id}/approve")->assertOk();
    $rows = sickMonthRows($tenant, $employee);

    expect($rows)->toHaveCount(1)
        ->and($rows[0]['first_day'])->toStartWith('2027-03-01')
        ->and($rows[0]['month_days'])->toBe(26)
        ->and($rows[0]['scheduled_days_28'])->toBe(24)
        ->and($rows[0]['floor'])->toBe(22)
        ->and($rows[0]['rule'])->toBe('weekly_days');

    test()->actingAs($hr)->putJson("http://{$tenant->subdomain}.ethr.test/api/v1/leave/{$second->public_id}/approve")->assertOk();

    expect(sickMonthRows($tenant, $employee))->toHaveCount(1);
});

it('keeps the stored month when the person is moved to a five-day shift afterwards', function () {
    [$tenant, $employee, $sick] = sickMonthSetup();
    $hr = createUser(['role' => UserRole::HR_ADMIN], $tenant);
    $request = sickMonthLeave($tenant, $employee, $sick, '2027-03-01', '2027-03-13', 12, LeaveStatus::PENDING);
    test()->actingAs($hr)->putJson("http://{$tenant->subdomain}.ethr.test/api/v1/leave/{$request->public_id}/approve")->assertOk();

    // Schedules are edited in place: the six-day assignment becomes a five-day one.
    ShiftAssignment::query()->delete();
    $five = Shift::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Five days', 'working_days' => '1,2,3,4,5']);
    ShiftAssignment::factory()->create([
        'tenant_id' => $tenant->id, 'assignable_type' => Employee::class, 'assignable_id' => $employee->id,
        'shift_id' => $five->id, 'effective_from' => '2024-01-01', 'effective_to' => null,
    ]);
    test()->travelTo(Carbon::parse('2027-03-15 10:00', 'Africa/Addis_Ababa'));

    $card = sickMonthCard($tenant, $employee, $sick);

    expect($card['month_days'])->toBe(26)
        ->and($card['days_allowed'])->toBe(156);
});

it('lets a six-day worker go past the 132nd day, which was the end of six months at 22', function () {
    [$tenant, $employee, $sick] = sickMonthSetup();
    // 132 charged days on Monday to Saturday from Mon 2027-03-01 end on Sat 2027-07-31.
    sickMonthLeave($tenant, $employee, $sick, '2027-03-01', '2027-07-31', 132);
    $person = createUser(['role' => UserRole::EMPLOYEE, 'employee_id' => $employee->id], $tenant);

    // Days 133 to 138: Mon 2 to Sat 7 August. Six months are 156 days for this person.
    test()->actingAs($person)
        ->postJson("http://{$tenant->subdomain}.ethr.test/api/v1/leave/request", [
            'leave_type_public_id' => $sick->public_id,
            'start_date' => '2027-08-02',
            'end_date' => '2027-08-07',
            'reason' => 'Still unwell',
        ])
        ->assertCreated();

    // Days 157 and 158 (Mon 30 August, Tue 31 August) are past the 156th.
    sickMonthLeave($tenant, $employee, $sick, '2027-08-09', '2027-08-28', 18);
    test()->actingAs($person)
        ->postJson("http://{$tenant->subdomain}.ethr.test/api/v1/leave/request", [
            'leave_type_public_id' => $sick->public_id,
            'start_date' => '2027-08-30',
            'end_date' => '2027-08-31',
            'reason' => 'Still unwell',
        ])
        ->assertUnprocessable()
        ->assertJsonPath('detail', __('leave.sick_beyond_six_months'));
});

it('ignores a stored month that belongs to another organisation', function () {
    [$tenant, $employee, $sick] = sickMonthSetup();
    $other = Tenant::factory()->create();
    test()->travelTo(Carbon::parse('2027-03-15 10:00', 'Africa/Addis_Ababa'));
    sickMonthLeave($tenant, $employee, $sick, '2027-03-01', '2027-03-13', 12);
    // The same person and day, filed under the wrong organisation with a month of 31.
    DB::table('sick_leave_periods')->insert([
        'tenant_id' => $other->id, 'employee_id' => $employee->id, 'first_day' => '2027-03-01',
        'month_days' => 31, 'scheduled_days_28' => 28, 'floor' => 22, 'rule' => 'weekly_days',
        'created_at' => now(), 'updated_at' => now(),
    ]);

    $card = sickMonthCard($tenant, $employee, $sick);

    expect($card['month_days'])->toBe(26);
});

it('takes a payslip deduction over the six-day month, logs it, and stores the month when it is processed', function () {
    [$tenant, $employee, $sick] = sickMonthSetup();
    $finance = createUser(['role' => UserRole::FINANCE_ADMIN], $tenant);
    // 26 charged days from Mon 2027-02-01 to Tue 2 March; days 27 to 30 are Wed 3 to Sat 6 March, at half pay.
    sickMonthLeave($tenant, $employee, $sick, '2027-02-01', '2027-03-02', 26);
    sickMonthLeave($tenant, $employee, $sick, '2027-03-03', '2027-03-06', 4);
    $engine = app(PayrollEngine::class);

    $run = $engine->process($tenant->id, Carbon::parse('2027-03-01'), Carbon::parse('2027-03-31'), $finance->id)->run;
    $entry = PayrollEntry::where('payroll_run_id', $run->id)->firstOrFail();
    $step = collect($entry->calculation_log['steps'])->firstWhere('step', 'sick_leave');

    // 1,000,000 x (4 x 500) / 26,000 = 76,923.08, rounded once. At 22 it would be 90,909.
    expect($step['deduction_cents'])->toBe(76923)
        ->and($step['month_days'])->toBe(26)
        ->and($step['daily_rate_cents'])->toBe(38462)
        ->and($step['deduction_rule'])->toBe('basic_over_period_month')
        ->and($step['half_pay_days'])->toEqual(4.0)
        ->and($step['groups'])->toEqual([[
            'first_day' => '2027-02-01', 'month_days' => 26, 'scheduled_days_28' => 24, 'floor' => 22, 'rule' => 'weekly_days',
            'half_pay_days' => 4.0, 'unpaid_days' => 0.0, 'probation_days' => 0, 'thousandths' => 2000,
        ]])
        ->and($entry->calculation_log['version'])->toBe('1.14');

    $rows = sickMonthRows($tenant, $employee);
    expect($rows)->toHaveCount(1)
        ->and($rows[0]['month_days'])->toBe(26)
        ->and($rows[0]['first_day'])->toStartWith('2027-02-01');
});

it('approves the run of a six-day worker: the check recomputes the same days it logged', function () {
    [$tenant, $employee, $sick] = sickMonthSetup();
    $finance = createUser(['role' => UserRole::FINANCE_ADMIN], $tenant);
    sickMonthLeave($tenant, $employee, $sick, '2027-02-01', '2027-03-02', 26);
    sickMonthLeave($tenant, $employee, $sick, '2027-03-03', '2027-03-06', 4);
    $engine = app(PayrollEngine::class);
    $run = $engine->process($tenant->id, Carbon::parse('2027-03-01'), Carbon::parse('2027-03-31'), $finance->id)->run;

    $approved = $engine->approve($run->refresh(), $finance->id);

    expect($approved->status)->toBe('approved');
});
