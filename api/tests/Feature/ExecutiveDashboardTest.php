<?php

declare(strict_types=1);

use App\Enums\EmployeeStatus;
use App\Enums\UserRole;
use App\Models\AttendanceRecord;
use App\Models\Branch;
use App\Models\CostCenter;
use App\Models\Department;
use App\Models\Employee;
use App\Models\LeaveBalance;
use App\Models\LeaveType;
use App\Models\PayrollEntry;
use App\Models\PayrollRun;
use App\Support\TenantTime;
use Carbon\Carbon;

// ── Executive Dashboard Overview ──

test('tenant admin can access executive dashboard', function () {
    $tenant = createTenant();
    actingAsUser(['role' => UserRole::TENANT_ADMIN], $tenant);

    Employee::factory()->count(5)->create(['tenant_id' => $tenant->id]);

    $response = test()->getJson("http://{$tenant->subdomain}.ethr.test/api/v1/dashboard/executive");

    $response->assertOk()
        ->assertJsonStructure([
            'headcount' => ['total', 'active', 'by_department'],
            'attendance_rate' => ['today', 'period'],
            'payroll_summary',
            'turnover',
            'workforce_growth',
            'leave_utilization',
        ]);
});

test('headcount returns correct numbers', function () {
    $tenant = createTenant();
    actingAsUser(['role' => UserRole::TENANT_ADMIN], $tenant);

    Employee::factory()->count(3)->create(['tenant_id' => $tenant->id]);
    Employee::factory()->create([
        'tenant_id' => $tenant->id,
        'status' => EmployeeStatus::TERMINATED,
    ]);

    $response = test()->getJson("http://{$tenant->subdomain}.ethr.test/api/v1/dashboard/executive");

    $response->assertOk();
    // `total` is who is on the books today, not every record ever made: the
    // terminated employee is not counted (2026-10-20, blueprint RP24).
    expect($response->json('headcount.total'))->toBe(3);
    expect($response->json('headcount.active'))->toBe(3);
});

test('leave utilization totals are tenths of a day, not float sums', function () {
    $tenant = createTenant();
    actingAsUser(['role' => UserRole::TENANT_ADMIN], $tenant);

    // Accrual writes balances in tenths (16 days / 12 months = 1.3 a month).
    // Summed as floats, 1.1 + 2.2 is 3.3000000000000003 and 0.1 + 0.2 is
    // 0.30000000000000004 — which the Overview tab printed verbatim.
    $leaveType = LeaveType::factory()->create(['tenant_id' => $tenant->id]);
    foreach ([[1.1, 0.1], [2.2, 0.2]] as [$entitled, $used]) {
        LeaveBalance::factory()->create([
            'tenant_id' => $tenant->id,
            'employee_id' => Employee::factory()->create(['tenant_id' => $tenant->id])->id,
            'leave_type_id' => $leaveType->id,
            'year' => now()->year,
            'entitled_days' => $entitled,
            'used_days' => $used,
        ]);
    }

    $response = test()->getJson("http://{$tenant->subdomain}.ethr.test/api/v1/dashboard/executive");

    $response->assertOk();
    expect($response->json('leave_utilization.entitled_days'))->toBe(3.3);
    expect($response->json('leave_utilization.used_days'))->toBe(0.3);
});

test('leave utilization counts carried days and an imported excess in what was available', function () {
    $tenant = createTenant();
    actingAsUser(['role' => UserRole::TENANT_ADMIN], $tenant);

    // 10.0 imported in March for a 16-day monthly type: entitled 4.0 and 6.0 kept; 2.0 carried; 7.0 used.
    LeaveBalance::factory()->create([
        'tenant_id' => $tenant->id,
        'employee_id' => Employee::factory()->create(['tenant_id' => $tenant->id])->id,
        'leave_type_id' => LeaveType::factory()->create(['tenant_id' => $tenant->id])->id,
        'year' => now()->year,
        'entitled_days' => 4,
        'carried_days' => 2,
        'imported_excess_days' => 6,
        'used_days' => 6,
    ]);

    $response = test()->getJson("http://{$tenant->subdomain}.ethr.test/api/v1/dashboard/executive");

    $response->assertOk();
    expect($response->json('leave_utilization.entitled_days'))->toEqual(12);
    expect($response->json('leave_utilization.utilization_rate'))->toEqual(50);
});

test('executive dashboard supports date range', function () {
    $tenant = createTenant();
    actingAsUser(['role' => UserRole::TENANT_ADMIN], $tenant);

    $response = test()->getJson("http://{$tenant->subdomain}.ethr.test/api/v1/dashboard/executive?from=2026-01-01&to=2026-06-30");

    $response->assertOk();
});

test('employee cannot access executive dashboard', function () {
    $tenant = createTenant();
    $employee = Employee::factory()->create(['tenant_id' => $tenant->id]);
    $user = createUser(['role' => UserRole::EMPLOYEE, 'employee_id' => $employee->id], $tenant);
    test()->actingAs($user);

    test()->getJson("http://{$tenant->subdomain}.ethr.test/api/v1/dashboard/executive")
        ->assertForbidden();
});

// ── Attendance Deep-dive ──

test('attendance deep-dive returns structured data', function () {
    $tenant = createTenant();
    actingAsUser(['role' => UserRole::TENANT_ADMIN], $tenant);

    $response = test()->getJson("http://{$tenant->subdomain}.ethr.test/api/v1/dashboard/executive/attendance");

    $response->assertOk()
        ->assertJsonStructure([
            'daily_trend',
            'by_department',
            'by_source',
            'by_hour',
            'top_late',
        ]);
});

test('attendance deep-dive buckets punches by weekday and hour in the organisation zone', function () {
    $tenant = createTenant(['timezone' => 'Africa/Addis_Ababa']);
    actingAsUser(['role' => UserRole::TENANT_ADMIN], $tenant);
    $employee = Employee::factory()->create(['tenant_id' => $tenant->id]);

    // Monday 2026-11-02: 05:30 UTC is 08:30 in Addis, 14:10 UTC is 17:10.
    AttendanceRecord::factory()->create([
        'tenant_id' => $tenant->id,
        'employee_id' => $employee->id,
        'date' => '2026-11-02',
        'check_in' => Carbon::parse('2026-11-02 05:30:00', 'UTC'),
        'check_out' => Carbon::parse('2026-11-02 14:10:00', 'UTC'),
    ]);
    // Tuesday, a check-in only, at the same local hour as Monday's.
    AttendanceRecord::factory()->create([
        'tenant_id' => $tenant->id,
        'employee_id' => $employee->id,
        'date' => '2026-11-03',
        'check_in' => Carbon::parse('2026-11-03 05:45:00', 'UTC'),
        'check_out' => null,
    ]);

    $response = test()->getJson("http://{$tenant->subdomain}.ethr.test/api/v1/dashboard/executive/attendance?from=2026-11-01&to=2026-11-30");

    $response->assertOk();
    expect($response->json('by_hour'))->toBe([
        ['weekday' => 1, 'hour' => 8, 'count' => 1],
        ['weekday' => 1, 'hour' => 17, 'count' => 1],
        ['weekday' => 2, 'hour' => 8, 'count' => 1],
    ]);
});

// ── Payroll Deep-dive ──

test('payroll deep-dive returns structured data', function () {
    $tenant = createTenant();
    actingAsUser(['role' => UserRole::TENANT_ADMIN], $tenant);

    PayrollRun::factory()->create([
        'tenant_id' => $tenant->id,
        'status' => 'completed',
        'gross_total_cents' => 5000000,
    ]);

    $response = test()->getJson("http://{$tenant->subdomain}.ethr.test/api/v1/dashboard/executive/payroll");

    $response->assertOk()
        ->assertJsonStructure([
            'monthly_trend',
            'overtime_trend',
            'by_department',
            'by_cost_center',
            'totals',
        ]);
});

test('overtime trend sums overtime pay from the calculation log, not a stored column', function () {
    $tenant = createTenant();
    actingAsUser(['role' => UserRole::TENANT_ADMIN], $tenant);

    $run = PayrollRun::factory()->create(['tenant_id' => $tenant->id, 'status' => 'completed', 'period_label' => 'August 2026']);
    $employeeA = Employee::factory()->create(['tenant_id' => $tenant->id]);
    $employeeB = Employee::factory()->create(['tenant_id' => $tenant->id]);

    PayrollEntry::factory()->create([
        'tenant_id' => $tenant->id,
        'payroll_run_id' => $run->id,
        'employee_id' => $employeeA->id,
        'calculation_log' => ['steps' => [
            ['step' => 'basic', 'basic_after_unpaid_leave_cents' => 500000],
            ['step' => 'overtime', 'overtime_minutes' => 120, 'overtime_amount_cents' => 15000],
        ]],
    ]);
    PayrollEntry::factory()->create([
        'tenant_id' => $tenant->id,
        'payroll_run_id' => $run->id,
        'employee_id' => $employeeB->id,
        'calculation_log' => ['steps' => [
            ['step' => 'overtime', 'overtime_minutes' => 60, 'overtime_amount_cents' => 7500],
        ]],
    ]);

    $response = test()->getJson("http://{$tenant->subdomain}.ethr.test/api/v1/dashboard/executive/payroll");

    $response->assertOk();
    $trend = collect($response->json('overtime_trend'))->keyBy('period');
    expect($trend->get('August 2026')['overtime_cents'])->toBe(22500);
    expect($trend->get('August 2026')['overtime_minutes'])->toBe(180);
});

test('the payroll forecast names the months it projects', function () {
    // Audit N34: runs carry the label PayrollEngine writes ("September 2026"),
    // and the projected bars came back as "September 2026 +1", "+2", "+3".
    $tenant = createTenant();
    actingAsUser(['role' => UserRole::TENANT_ADMIN], $tenant);

    foreach (['2026-07-01', '2026-08-01', '2026-09-01'] as $i => $start) {
        $month = Carbon::parse($start);
        PayrollRun::factory()->create([
            'tenant_id' => $tenant->id,
            'status' => 'completed',
            'period_label' => $month->format('F Y'),
            'period_start' => $month->toDateString(),
            'period_end' => $month->copy()->endOfMonth()->toDateString(),
            'gross_total_cents' => 100000 * ($i + 1),
        ]);
    }

    $labels = collect(
        test()->getJson("http://{$tenant->subdomain}.ethr.test/api/v1/dashboard/executive/forecast")
            ->assertOk()
            ->json('payroll_gross.projected'),
    )->pluck('label')->all();

    expect($labels)->toBe(['October 2026', 'November 2026', 'December 2026']);
});

test('monthly payroll trend shows the latest twelve runs, oldest first', function () {
    $tenant = createTenant();
    actingAsUser(['role' => UserRole::TENANT_ADMIN], $tenant);

    // Thirteen months of completed runs: the trend's window is twelve, so
    // exactly one must fall off — and it has to be the oldest one. Each run
    // pays one employee of a branch, so the branch-scoped query (summed from
    // entries rather than read from the run) is held to the same window.
    $branch = Branch::factory()->create(['tenant_id' => $tenant->id]);
    $employee = Employee::factory()->create(['tenant_id' => $tenant->id, 'branch_id' => $branch->id]);
    foreach (range(12, 0) as $monthsAgo) {
        $month = now()->startOfMonth()->subMonths($monthsAgo);
        $run = PayrollRun::factory()->create([
            'tenant_id' => $tenant->id,
            'status' => 'completed',
            'period_label' => $month->format('Y-m'),
            'period_start' => $month->toDateString(),
            'period_end' => $month->copy()->endOfMonth()->toDateString(),
            'gross_total_cents' => 100000,
        ]);
        PayrollEntry::factory()->create([
            'tenant_id' => $tenant->id,
            'payroll_run_id' => $run->id,
            'employee_id' => $employee->id,
        ]);
    }

    foreach (['', "?branch={$branch->public_id}"] as $scope) {
        $periods = collect(
            test()->getJson("http://{$tenant->subdomain}.ethr.test/api/v1/dashboard/executive/payroll{$scope}")
                ->assertOk()
                ->json('monthly_trend'),
        )->pluck('period');

        expect($periods)->toHaveCount(12)
            ->and($periods->first())->toBe(now()->startOfMonth()->subMonths(11)->format('Y-m'))
            ->and($periods->last())->toBe(now()->format('Y-m'));
    }

    $forecast = test()->getJson("http://{$tenant->subdomain}.ethr.test/api/v1/dashboard/executive/forecast")
        ->assertOk()
        ->json('payroll_gross.history');

    expect(collect($forecast)->pluck('month')->last())->toBe(now()->format('Y-m'));
});

test('overtime trend excludes draft payroll runs', function () {
    $tenant = createTenant();
    actingAsUser(['role' => UserRole::TENANT_ADMIN], $tenant);

    $run = PayrollRun::factory()->create(['tenant_id' => $tenant->id, 'status' => 'draft', 'period_label' => 'September 2026']);
    $employee = Employee::factory()->create(['tenant_id' => $tenant->id]);
    PayrollEntry::factory()->create([
        'tenant_id' => $tenant->id,
        'payroll_run_id' => $run->id,
        'employee_id' => $employee->id,
        'calculation_log' => ['steps' => [
            ['step' => 'overtime', 'overtime_minutes' => 60, 'overtime_amount_cents' => 7500],
        ]],
    ]);

    $response = test()->getJson("http://{$tenant->subdomain}.ethr.test/api/v1/dashboard/executive/payroll");

    $response->assertOk();
    expect(collect($response->json('overtime_trend'))->pluck('period'))->not->toContain('September 2026');
});

test('payroll by cost center sums gross pay per center and buckets unassigned employees', function (?string $utc) {
    if ($utc !== null) {
        $this->travelTo(Carbon::parse($utc, 'UTC'));
    }

    // Gregorian: the run covers the Gregorian month, and so must the default period.
    $tenant = createTenant(['settings' => ['calendar' => 'gregorian']]);
    actingAsUser(['role' => UserRole::TENANT_ADMIN], $tenant);

    // Completed, not the factory's draft: a draft run counts in no payroll figure.
    // The organisation's month in its own zone, not the factory's UTC month:
    // the two differ from 21:00 UTC on a month's last day.
    $today = TenantTime::today($tenant);
    $run = PayrollRun::factory()->create([
        'tenant_id' => $tenant->id,
        'status' => 'completed',
        'period_start' => $today->startOfMonth()->toDateString(),
        'period_end' => $today->endOfMonth()->toDateString(),
    ]);
    $engineering = CostCenter::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Engineering']);

    $withCostCenter = Employee::factory()->create(['tenant_id' => $tenant->id, 'cost_center_id' => $engineering->id]);
    $withoutCostCenter = Employee::factory()->create(['tenant_id' => $tenant->id, 'cost_center_id' => null]);

    PayrollEntry::factory()->create([
        'tenant_id' => $tenant->id,
        'payroll_run_id' => $run->id,
        'employee_id' => $withCostCenter->id,
        'gross_cents' => 300000,
    ]);
    PayrollEntry::factory()->create([
        'tenant_id' => $tenant->id,
        'payroll_run_id' => $run->id,
        'employee_id' => $withoutCostCenter->id,
        'gross_cents' => 100000,
    ]);

    $response = test()->getJson("http://{$tenant->subdomain}.ethr.test/api/v1/dashboard/executive/payroll");

    $response->assertOk();
    $byCostCenter = collect($response->json('by_cost_center'))->keyBy('cost_center');
    expect($byCostCenter->get('Engineering')['total_gross_cents'])->toBe(300000);
    expect($byCostCenter->get('Engineering')['employee_count'])->toBe(1);
    // Not silently dropped — a tenant that hasn't finished assigning cost
    // centers still sees that payroll accounted for, just unlabelled.
    expect($byCostCenter->get('Unassigned')['total_gross_cents'])->toBe(100000);
})->with([
    'at the hour it runs' => [null],
    // The hour CI failed this on PR #986: still 30 November in UTC.
    'on 1 December in Addis Ababa, 30 November in UTC' => ['2026-11-30 21:30:00'],
]);

// ── Workforce Deep-dive ──

test('workforce deep-dive returns demographics', function () {
    $tenant = createTenant();
    actingAsUser(['role' => UserRole::TENANT_ADMIN], $tenant);

    Employee::factory()->count(3)->create([
        'tenant_id' => $tenant->id,
        'gender' => 'male',
    ]);
    Employee::factory()->count(2)->create([
        'tenant_id' => $tenant->id,
        'gender' => 'female',
    ]);

    $response = test()->getJson("http://{$tenant->subdomain}.ethr.test/api/v1/dashboard/executive/workforce");

    $response->assertOk()
        ->assertJsonStructure([
            'headcount_trend',
            'by_department',
            'by_gender',
            'by_tenure',
        ]);

    $genders = collect($response->json('by_gender'));
    expect($genders->sum('count'))->toBe(5);
});

// ── Department Analytics ──

test('tenant admin can compare departments', function () {
    $tenant = createTenant();
    actingAsUser(['role' => UserRole::TENANT_ADMIN], $tenant);

    $dept = Department::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Engineering']);
    Employee::factory()->count(4)->create([
        'tenant_id' => $tenant->id,
        'department_id' => $dept->id,
    ]);

    $response = test()->getJson("http://{$tenant->subdomain}.ethr.test/api/v1/analytics/departments");

    $response->assertOk()
        ->assertJsonStructure(['departments']);
    expect($response->json('departments.0.headcount'))->toBe(4);
});

test('department detail returns employee breakdown', function () {
    $tenant = createTenant();
    actingAsUser(['role' => UserRole::TENANT_ADMIN], $tenant);

    $dept = Department::factory()->create(['tenant_id' => $tenant->id]);
    Employee::factory()->count(2)->create([
        'tenant_id' => $tenant->id,
        'department_id' => $dept->id,
    ]);

    $response = test()->getJson("http://{$tenant->subdomain}.ethr.test/api/v1/analytics/departments/{$dept->public_id}");

    $response->assertOk()
        ->assertJsonPath('headcount', 2);
});

// ── Branch Analytics ──

test('tenant admin can compare branches', function () {
    $tenant = createTenant();
    actingAsUser(['role' => UserRole::TENANT_ADMIN], $tenant);

    $branch = Branch::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Addis Ababa']);
    Employee::factory()->count(3)->create([
        'tenant_id' => $tenant->id,
        'branch_id' => $branch->id,
    ]);

    $response = test()->getJson("http://{$tenant->subdomain}.ethr.test/api/v1/analytics/branches");

    $response->assertOk()
        ->assertJsonStructure(['branches']);
});

test('branch detail returns department breakdown', function () {
    $tenant = createTenant();
    actingAsUser(['role' => UserRole::TENANT_ADMIN], $tenant);

    $branch = Branch::factory()->create(['tenant_id' => $tenant->id]);
    Department::factory()->count(2)->create([
        'tenant_id' => $tenant->id,
        'branch_id' => $branch->id,
    ]);

    $response = test()->getJson("http://{$tenant->subdomain}.ethr.test/api/v1/analytics/branches/{$branch->public_id}");

    $response->assertOk();
    expect($response->json('departments'))->toHaveCount(2);
});

// ── Auth ──

test('executive dashboard requires auth', function () {
    $tenant = createTenant(['subdomain' => 'authtest']);
    test()->getJson('http://authtest.ethr.test/api/v1/dashboard/executive')
        ->assertUnauthorized();
});

test('analytics requires auth', function () {
    $tenant = createTenant(['subdomain' => 'authtest']);
    test()->getJson('http://authtest.ethr.test/api/v1/analytics/departments')
        ->assertUnauthorized();
});
