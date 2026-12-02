<?php

declare(strict_types=1);

use App\Enums\AccrualType;
use App\Enums\LeaveStatus;
use App\Enums\UserRole;
use App\Exceptions\PayrollRunRefused;
use App\Models\Employee;
use App\Models\LeaveBalance;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\PayrollEntry;
use App\Models\PayrollRule;
use App\Models\Shift;
use App\Models\ShiftAssignment;
use App\Models\Tenant;
use App\Services\Leave\LeaveYear;
use App\Services\Leave\SickLeaveTiers;
use App\Services\Payroll\PayrollEngine;
use App\Services\Payroll\StatutoryRules;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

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

/*
 * Review fixes (2026-12-02): who may touch the new table and column, the period whose first day
 * moves after processing, the counting kind of a stored month, and the real path end to end.
 */

function sickMonthApi(Tenant $tenant, string $path = ''): string
{
    return "http://{$tenant->subdomain}.ethr.test/api/v1/leave{$path}";
}

it('lets a person with no sick leave file, be approved and be paid with the new table and column gone', function () {
    [$tenant, $employee] = sickMonthSetup(false);
    $annual = LeaveType::factory()->create([
        'tenant_id' => $tenant->id, 'code' => 'annual', 'is_paid' => true, 'default_days' => 16, 'follows_art85' => false,
        'min_notice_days' => 0, 'accrual_type' => AccrualType::ANNUAL,
    ]);
    Schema::drop('sick_leave_periods');
    Schema::table('leave_requests', fn (Blueprint $t) => $t->dropColumn('statutory_tag'));
    $person = createUser(['role' => UserRole::EMPLOYEE, 'employee_id' => $employee->id], $tenant);
    $hr = createUser(['role' => UserRole::HR_ADMIN], $tenant);
    $finance = createUser(['role' => UserRole::FINANCE_ADMIN], $tenant);
    test()->travelTo(Carbon::parse('2027-02-01 09:00', 'UTC'));

    $id = test()->actingAs($person)->postJson(sickMonthApi($tenant, '/request'), [
        'leave_type_public_id' => $annual->public_id, 'start_date' => '2027-03-08', 'end_date' => '2027-03-09', 'reason' => 'Family',
    ])->assertCreated()->json('public_id');
    test()->actingAs($hr)->putJson(sickMonthApi($tenant, "/{$id}/approve"))->assertOk();
    $run = app(PayrollEngine::class)->process($tenant->id, Carbon::parse('2027-03-01'), Carbon::parse('2027-03-31'), $finance->id)->run;

    expect(PayrollEntry::where('payroll_run_id', $run->id)->count())->toBe(1);
});

it('refuses to approve a run when a period that moved its first day after processing changes the month', function () {
    [$tenant, $employee, $sick] = sickMonthSetup(false);
    $hr = createUser(['role' => UserRole::HR_ADMIN], $tenant);
    $finance = createUser(['role' => UserRole::FINANCE_ADMIN], $tenant);
    // Monday to Friday to Sun 2027-01-31, Monday to Saturday from Mon 2027-02-01.
    $five = Shift::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Five', 'working_days' => '1,2,3,4,5']);
    $six = Shift::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Six', 'working_days' => '1,2,3,4,5,6']);
    ShiftAssignment::factory()->create(['tenant_id' => $tenant->id, 'assignable_type' => Employee::class, 'assignable_id' => $employee->id, 'shift_id' => $five->id, 'effective_from' => '2024-01-01', 'effective_to' => '2027-01-31']);
    ShiftAssignment::factory()->create(['tenant_id' => $tenant->id, 'assignable_type' => Employee::class, 'assignable_id' => $employee->id, 'shift_id' => $six->id, 'effective_from' => '2027-02-01', 'effective_to' => null]);
    // From Mon 2027-02-01: S = 24 (four weeks of six), M = 26. Days 27 on are 3 to 6 March, at half pay.
    $first = sickMonthLeave($tenant, $employee, $sick, '2027-02-01', '2027-03-06', 30, LeaveStatus::PENDING);
    test()->actingAs($hr)->putJson(sickMonthApi($tenant, "/{$first->public_id}/approve"))->assertOk();
    $engine = app(PayrollEngine::class);
    $run = $engine->process($tenant->id, Carbon::parse('2027-03-01'), Carbon::parse('2027-03-31'), $finance->id)->run;
    $step = collect(PayrollEntry::where('payroll_run_id', $run->id)->firstOrFail()->calculation_log['steps'])->firstWhere('step', 'sick_leave');
    expect($step['groups'][0]['first_day'])->toBe('2027-02-01')->and($step['groups'][0]['month_days'])->toBe(26);

    // Mon 2027-01-25 to Fri 29 January: the period now starts there. S from 25 January = 5 (25 to 29 Jan)
    // + 18 (Mondays to Saturdays 1 to 20 Feb, three weeks) = 23, M = ceil(13 x 23 / 12) = 25.
    $earlier = sickMonthLeave($tenant, $employee, $sick, '2027-01-25', '2027-01-29', 5, LeaveStatus::PENDING);
    test()->actingAs($hr)->putJson(sickMonthApi($tenant, "/{$earlier->public_id}/approve"))->assertOk();

    expect(fn () => $engine->approve($run->refresh(), $finance->id))->toThrow(PayrollRunRefused::class);
});

it('keeps the month of a calendar-day period apart from a working-day period that starts the same day', function () {
    [$tenant, $employee, $sick] = sickMonthSetup(false);
    $hr = createUser(['role' => UserRole::HR_ADMIN], $tenant);
    $hr2 = createUser(['role' => UserRole::HR_ADMIN], $tenant);
    $calendar = LeaveType::factory()->create([
        'tenant_id' => $tenant->id, 'code' => 'sick_cal', 'is_paid' => true, 'default_days' => 30, 'follows_art85' => true,
        'counts_calendar_days' => true, 'min_notice_days' => 0,
    ]);
    $first = sickMonthLeave($tenant, $employee, $calendar, '2027-03-01', '2027-03-07', 7, LeaveStatus::PENDING);
    test()->actingAs($hr)->putJson(sickMonthApi($tenant, "/{$first->public_id}/approve"))->assertOk();
    expect(collect(sickMonthRows($tenant, $employee))->pluck('month_days')->all())->toBe([31]);
    test()->actingAs($hr2)->putJson(sickMonthApi($tenant, "/{$first->public_id}/recall"), ['reason' => 'Back at work'])->assertOk();

    // Monday to Friday from Mon 2027-03-01: S = 20, M = 22, whatever the recalled request left behind.
    $second = sickMonthLeave($tenant, $employee, $sick, '2027-03-01', '2027-03-05', 5, LeaveStatus::PENDING);
    test()->actingAs($hr)->putJson(sickMonthApi($tenant, "/{$second->public_id}/approve"))->assertOk();
    test()->travelTo(Carbon::parse('2027-03-15 10:00', 'Africa/Addis_Ababa'));

    $rows = collect(sickMonthRows($tenant, $employee))->sortBy('calendar_days')->values();
    expect($rows)->toHaveCount(2)
        ->and((int) $rows[0]['calendar_days'])->toBe(0)->and($rows[0]['month_days'])->toBe(22)
        ->and((int) $rows[1]['calendar_days'])->toBe(1)->and($rows[1]['month_days'])->toBe(31)
        ->and(sickMonthCard($tenant, $employee, $sick)['month_days'])->toBe(22);
});

it('shows 31 days and 186 for a calendar-day type with no sick leave yet', function () {
    [$tenant, $employee] = sickMonthSetup(false);
    $calendar = LeaveType::factory()->create([
        'tenant_id' => $tenant->id, 'code' => 'sick_cal', 'follows_art85' => true, 'counts_calendar_days' => true,
    ]);
    $service = app(SickLeaveTiers::class);
    $day = Carbon::parse('2027-03-15');

    expect($service->standing($employee, $day, $calendar))->toMatchArray(['month_days' => 31, 'days_allowed' => 186, 'days_taken' => 0])
        ->and($service->standing($employee, $day))->toMatchArray(['month_days' => 22, 'days_allowed' => 132]);
});

it('goes the whole real way: filed, approved and processed through the API, with the month stored and 250,000 deducted', function () {
    [$tenant, $employee, $sick] = sickMonthSetup();
    $hr = createUser(['role' => UserRole::HR_ADMIN], $tenant);
    $hr2 = createUser(['role' => UserRole::HR_ADMIN], $tenant);
    $finance = createUser(['role' => UserRole::FINANCE_ADMIN], $tenant);
    test()->travelTo(Carbon::parse('2027-01-15 09:00', 'UTC'));

    // 26 full-pay days Mon 2027-02-01 to Tue 2 March, then 13 at half pay, Wed 3 to Wed 17 March (six-day week).
    foreach ([['2027-02-01', '2027-03-02'], ['2027-03-03', '2027-03-17']] as [$from, $to]) {
        $id = test()->actingAs($hr)->postJson(sickMonthApi($tenant, '/request'), [
            'leave_type_public_id' => $sick->public_id, 'employee_public_id' => $employee->public_id,
            'start_date' => $from, 'end_date' => $to, 'reason' => 'Surgery',
        ])->assertCreated()->json('public_id');
        test()->actingAs($hr2)->putJson(sickMonthApi($tenant, "/{$id}/approve"))->assertOk();
    }
    $run = app(PayrollEngine::class)->process($tenant->id, Carbon::parse('2027-03-01'), Carbon::parse('2027-03-31'), $finance->id)->run;
    $step = collect(PayrollEntry::where('payroll_run_id', $run->id)->firstOrFail()->calculation_log['steps'])->firstWhere('step', 'sick_leave');
    $rows = sickMonthRows($tenant, $employee);

    expect($step['deduction_cents'])->toBe(250000)
        ->and($rows)->toHaveCount(1)
        ->and($rows[0]['month_days'])->toBe(26)
        ->and($rows[0]['first_day'])->toStartWith('2027-02-01')
        ->and(LeaveRequest::where('employee_id', $employee->id)->whereNotNull('statutory_tag')->count())->toBe(0);
});

/*
 * The Pagume rule and the sick month in one entry (PYR-ALW-07 and LVR-SICK-07): a daily_rate
 * period that holds the five Pagume days of 2026 (6 to 10 September) for a person with 13 half-pay
 * sick days in a period whose month is 26. Worked by hand, basic 1,000,000, a fixed non-taxable
 * allowance of 60,000, September has 30 days:
 *   Pagume basic   = 1,000,000 x 12 x 5 / 365 = 164,383.56, so 164,384
 *   other basic    = 1,000,000 x 25 / 30       = 833,333.33, so 833,333   -> period basic 997,717
 *   sick deduction = 1,000,000 x (13 x 500) / 26,000 = 250,000            -> basic 747,717
 *   allowance      = 60,000 x 12 x 5 / 365 = 9,863.01 -> 9,863, plus 60,000 x 25 / 30 = 50,000 -> 59,863
 *   gross          = 747,717 + 59,863 = 807,580
 */
it('pays a Pagume period and a sick month of 26 in one entry, and replays it with no difference', function () {
    [$tenant, $employee] = sickMonthSetup(false);
    $tenant->update(['settings' => ['pagumen_proration_strategy' => 'daily_rate']]);
    app(StatutoryRules::class)->forget();
    PayrollRule::factory()->fixed(60_000)->create(['tenant_id' => $tenant->id, 'name' => 'Transport', 'is_taxable' => false]);
    $calendar = LeaveType::factory()->create([
        'tenant_id' => $tenant->id, 'code' => 'sick_cal', 'is_paid' => true, 'follows_art85' => true, 'counts_calendar_days' => true,
    ]);
    // 26 full-pay days 6 to 31 August, then 13 half-pay days 1 to 13 September, under a stored month of 26.
    sickMonthLeave($tenant, $employee, $calendar, '2026-08-06', '2026-08-31', 26);
    sickMonthLeave($tenant, $employee, $calendar, '2026-09-01', '2026-09-13', 13);
    DB::table('sick_leave_periods')->insert([
        'tenant_id' => $tenant->id, 'employee_id' => $employee->id, 'first_day' => '2026-08-06', 'calendar_days' => true,
        'month_days' => 26, 'scheduled_days_28' => null, 'floor' => 22, 'rule' => 'weekly_days', 'created_at' => now(), 'updated_at' => now(),
    ]);
    $finance = createUser(['role' => UserRole::FINANCE_ADMIN], $tenant);
    $engine = app(PayrollEngine::class);

    $run = $engine->process($tenant->id, Carbon::parse('2026-09-01'), Carbon::parse('2026-09-30'), $finance->id)->run;
    $entry = PayrollEntry::where('payroll_run_id', $run->id)->sole();
    $steps = collect($entry->calculation_log['steps']);

    expect($entry->calculation_log['version'])->toBe('1.14')
        ->and($steps->firstWhere('step', 'proration')['prorated_basic_cents'])->toBe(997_717)
        ->and($steps->firstWhere('step', 'sick_leave')['deduction_cents'])->toBe(250_000)
        ->and($steps->firstWhere('step', 'sick_leave')['month_days'])->toBe(26)
        ->and($steps->firstWhere('step', 'allowances')['items'][0]['amount_cents'])->toBe(59_863)
        ->and($entry->basic_salary_cents)->toBe(747_717)
        ->and($entry->gross_cents)->toBe(807_580);

    $result = $engine->counterfactual($entry);

    expect($result['due']['gross_cents'])->toBe($result['paid']['gross_cents'])
        ->and($result['due']['net_cents'])->toBe($result['paid']['net_cents'])
        ->and($result['due']['basic_cents'])->toBe(747_717)
        ->and($result['paid']['gross_cents'])->toBe(807_580);
});
