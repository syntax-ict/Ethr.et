<?php

declare(strict_types=1);

use App\Enums\LeaveStatus;
use App\Enums\UserRole;
use App\Models\Employee;
use App\Models\Holiday;
use App\Models\LeaveBalance;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Services\Leave\LeaveBalanceService;
use App\Services\Leave\LeaveDayCalculator;
use Carbon\Carbon;

// ── Leave Type CRUD ──

test('hr admin can create a leave type', function () {
    $tenant = createTenant();
    actingAsUser(['role' => UserRole::HR_ADMIN], $tenant);

    $response = test()->postJson("http://{$tenant->subdomain}.ethr.test/api/v1/leave-types", [
        'name' => 'Annual Leave',
        'code' => 'annual',
        'default_days' => 20,
        'accrual_type' => 'annual',
        'min_notice_days' => 3,
        // An annual type is held to the law at every length of service (LVR-ENT-06): 20 with no step
        // is below 21 from 11 completed years, so the step is stated.
        'seniority_every_years' => 2,
        'seniority_extra_days' => 1,
    ]);

    $response->assertStatus(201)
        ->assertJsonPath('name', 'Annual Leave')
        ->assertJsonPath('code', 'annual')
        ->assertJsonMissingPath('id');

    expect($response->json('default_days'))->toBeNumeric();
    expect((float) $response->json('default_days'))->toBe(20.0);
});

test('employee cannot create leave type', function () {
    $tenant = createTenant();
    $employee = Employee::factory()->create(['tenant_id' => $tenant->id]);
    $user = createUser(['role' => UserRole::EMPLOYEE, 'employee_id' => $employee->id], $tenant);
    test()->actingAs($user);

    test()->postJson("http://{$tenant->subdomain}.ethr.test/api/v1/leave-types", [
        'name' => 'Test',
        'code' => 'test',
        'default_days' => 5,
        'accrual_type' => 'annual',
    ])->assertForbidden();
});

test('employee can list leave types', function () {
    $tenant = createTenant();
    $employee = Employee::factory()->create(['tenant_id' => $tenant->id]);
    $user = createUser(['role' => UserRole::EMPLOYEE, 'employee_id' => $employee->id], $tenant);
    test()->actingAs($user);

    LeaveType::factory()->count(3)->sequence(
        ['code' => 'annual'],
        ['code' => 'sick'],
        ['code' => 'personal'],
    )->create(['tenant_id' => $tenant->id]);

    $response = test()->getJson("http://{$tenant->subdomain}.ethr.test/api/v1/leave-types");

    $response->assertOk()
        ->assertJsonCount(3, 'data');
});

test('hr admin can update leave type', function () {
    $tenant = createTenant();
    actingAsUser(['role' => UserRole::HR_ADMIN], $tenant);

    $leaveType = LeaveType::factory()->create(['tenant_id' => $tenant->id, 'code' => 'annual_upd']);

    $response = test()->putJson("http://{$tenant->subdomain}.ethr.test/api/v1/leave-types/{$leaveType->public_id}", [
        'default_days' => 25,
    ]);

    $response->assertOk();
    expect((float) $response->json('default_days'))->toBe(25.0);
});

test('hr admin can delete leave type', function () {
    $tenant = createTenant();
    actingAsUser(['role' => UserRole::HR_ADMIN], $tenant);

    $leaveType = LeaveType::factory()->create(['tenant_id' => $tenant->id, 'code' => 'del_test']);

    test()->deleteJson("http://{$tenant->subdomain}.ethr.test/api/v1/leave-types/{$leaveType->public_id}")
        ->assertNoContent();
});

test('leave type creation is audit logged', function () {
    $tenant = createTenant();
    actingAsUser(['role' => UserRole::HR_ADMIN], $tenant);

    test()->postJson("http://{$tenant->subdomain}.ethr.test/api/v1/leave-types", [
        'name' => 'Audit Type',
        'code' => 'audit_type',
        'default_days' => 5,
        'accrual_type' => 'annual',
    ])->assertStatus(201);

    $this->assertDatabaseHas('audit_log', [
        'action' => 'leave_type.created',
    ]);
});

// ── Leave Request Submission ──

test('employee can submit leave request', function () {
    $tenant = createTenant();
    $employee = Employee::factory()->create(['tenant_id' => $tenant->id, 'gender' => 'male']);
    $user = createUser(['role' => UserRole::EMPLOYEE, 'employee_id' => $employee->id], $tenant);
    test()->actingAs($user);

    $leaveType = LeaveType::factory()->create([
        'tenant_id' => $tenant->id,
        'code' => 'annual_req',
        'default_days' => 20,
        'min_notice_days' => 0,
    ]);

    LeaveBalance::factory()->create([
        'tenant_id' => $tenant->id,
        'employee_id' => $employee->id,
        'leave_type_id' => $leaveType->id,
        'year' => now()->year,
        'entitled_days' => 20,
    ]);

    $start = now()->addDays(1)->startOfDay();
    while ($start->isWeekend()) {
        $start->addDay();
    }
    $end = $start->copy()->addDays(4);
    while ($end->isWeekend()) {
        $end->addDay();
    }

    $response = test()->postJson("http://{$tenant->subdomain}.ethr.test/api/v1/leave/request", [
        'leave_type_public_id' => $leaveType->public_id,
        'start_date' => $start->format('Y-m-d'),
        'end_date' => $end->format('Y-m-d'),
        'reason' => 'Family vacation',
    ]);

    $response->assertStatus(201)
        ->assertJsonPath('status', 'pending')
        ->assertJsonMissingPath('id');
});

test('a deactivated leave type cannot be requested', function () {
    // The rule only checked that the type existed. An employee could request
    // leave of a type HR had switched off, and LeaveBalanceService then
    // granted that type's default_days to cover it.
    $tenant = createTenant();
    $employee = Employee::factory()->create(['tenant_id' => $tenant->id]);
    test()->actingAs(createUser(['role' => UserRole::EMPLOYEE, 'employee_id' => $employee->id], $tenant));

    $retired = LeaveType::factory()->create([
        'tenant_id' => $tenant->id,
        'code' => 'retired_type',
        'default_days' => 20,
        'min_notice_days' => 0,
        'is_active' => false,
    ]);

    $start = now()->addDays(1)->startOfDay();
    while ($start->isWeekend()) {
        $start->addDay();
    }

    test()->postJson("http://{$tenant->subdomain}.ethr.test/api/v1/leave/request", [
        'leave_type_public_id' => $retired->public_id,
        'start_date' => $start->format('Y-m-d'),
        'end_date' => $start->format('Y-m-d'),
    ])->assertUnprocessable()->assertJsonValidationErrors('leave_type_public_id');

    expect(LeaveBalance::query()->where('employee_id', $employee->id)->exists())->toBeFalse();
});

test('leave request checks insufficient balance', function () {
    $tenant = createTenant();
    $employee = Employee::factory()->create(['tenant_id' => $tenant->id]);
    $user = createUser(['role' => UserRole::EMPLOYEE, 'employee_id' => $employee->id], $tenant);
    test()->actingAs($user);

    $leaveType = LeaveType::factory()->create([
        'tenant_id' => $tenant->id,
        'code' => 'low_bal',
        'default_days' => 2,
        'min_notice_days' => 0,
    ]);

    LeaveBalance::factory()->create([
        'tenant_id' => $tenant->id,
        'employee_id' => $employee->id,
        'leave_type_id' => $leaveType->id,
        'year' => now()->year,
        'entitled_days' => 2,
    ]);

    $start = now()->addDay()->startOfDay();
    while ($start->isWeekend()) {
        $start->addDay();
    }
    $end = $start->copy()->addWeeks(2);

    test()->postJson("http://{$tenant->subdomain}.ethr.test/api/v1/leave/request", [
        'leave_type_public_id' => $leaveType->public_id,
        'start_date' => $start->format('Y-m-d'),
        'end_date' => $end->format('Y-m-d'),
    ])->assertStatus(422)
        ->assertJsonPath('title', 'Insufficient Leave Balance');
});

test('a balance of exactly one day, kept in tenths, still covers a one-day request', function () {
    $tenant = createTenant();
    $employee = Employee::factory()->create(['tenant_id' => $tenant->id]);
    $user = createUser(['role' => UserRole::EMPLOYEE, 'employee_id' => $employee->id], $tenant);
    test()->actingAs($user);

    $leaveType = LeaveType::factory()->create([
        'tenant_id' => $tenant->id,
        'code' => 'tenths',
        'default_days' => 5,
        'min_notice_days' => 0,
    ]);

    // 4.6 - 3.6 in floats is 0.99999999999999956, so the remaining balance
    // read as just under one day: a one-day request was refused as
    // "insufficient", and the dashboard printed the long decimal.
    LeaveBalance::factory()->create([
        'tenant_id' => $tenant->id,
        'employee_id' => $employee->id,
        'leave_type_id' => $leaveType->id,
        'year' => now()->year,
        'entitled_days' => 4.6,
        'used_days' => 3.6,
    ]);

    test()->getJson("http://{$tenant->subdomain}.ethr.test/api/v1/dashboard/employee")
        ->assertOk()
        ->assertJsonPath('leave_balances.0.remaining', 1);

    $day = now()->addDay()->startOfDay();
    while ($day->isWeekend()) {
        $day->addDay();
    }

    test()->postJson("http://{$tenant->subdomain}.ethr.test/api/v1/leave/request", [
        'leave_type_public_id' => $leaveType->public_id,
        'start_date' => $day->format('Y-m-d'),
        'end_date' => $day->format('Y-m-d'),
    ])->assertStatus(201);
});

test('leave request detects overlap', function () {
    $tenant = createTenant();
    $employee = Employee::factory()->create(['tenant_id' => $tenant->id]);
    $user = createUser(['role' => UserRole::EMPLOYEE, 'employee_id' => $employee->id], $tenant);
    test()->actingAs($user);

    $leaveType = LeaveType::factory()->create([
        'tenant_id' => $tenant->id,
        'code' => 'overlap_test',
        'default_days' => 30,
        'min_notice_days' => 0,
    ]);

    LeaveBalance::factory()->create([
        'tenant_id' => $tenant->id,
        'employee_id' => $employee->id,
        'leave_type_id' => $leaveType->id,
        'year' => now()->year,
        'entitled_days' => 30,
    ]);

    $start = now()->addDays(1)->startOfDay();
    while ($start->isWeekend()) {
        $start->addDay();
    }
    $end = $start->copy()->addDays(2);

    LeaveRequest::factory()->create([
        'tenant_id' => $tenant->id,
        'employee_id' => $employee->id,
        'leave_type_id' => $leaveType->id,
        'start_date' => $start,
        'end_date' => $end,
        'days' => 3,
        'status' => LeaveStatus::PENDING,
    ]);

    test()->postJson("http://{$tenant->subdomain}.ethr.test/api/v1/leave/request", [
        'leave_type_public_id' => $leaveType->public_id,
        'start_date' => $start->format('Y-m-d'),
        'end_date' => $end->format('Y-m-d'),
    ])->assertStatus(422)
        ->assertJsonPath('title', 'Overlapping Leave Request');
});

test('maternity leave restricted to female employees', function () {
    $tenant = createTenant();
    $employee = Employee::factory()->create([
        'tenant_id' => $tenant->id,
        'gender' => 'male',
    ]);
    $user = createUser(['role' => UserRole::EMPLOYEE, 'employee_id' => $employee->id], $tenant);
    test()->actingAs($user);

    $leaveType = LeaveType::factory()->maternity()->create([
        'tenant_id' => $tenant->id,
        'code' => 'maternity_test',
        'min_notice_days' => 0,
    ]);

    $start = now()->addDay();
    while ($start->isWeekend()) {
        $start->addDay();
    }

    test()->postJson("http://{$tenant->subdomain}.ethr.test/api/v1/leave/request", [
        'leave_type_public_id' => $leaveType->public_id,
        'start_date' => $start->format('Y-m-d'),
        'end_date' => $start->copy()->addDays(5)->format('Y-m-d'),
    ])->assertStatus(422)
        ->assertJsonPath('title', 'Leave Type Restricted');
});

test('maternity leave spanning 120 calendar days across four months is approved and deducted correctly', function () {
    $tenant = createTenant();
    $employee = Employee::factory()->create([
        'tenant_id' => $tenant->id,
        'gender' => 'female',
    ]);
    $user = createUser(['role' => UserRole::EMPLOYEE, 'employee_id' => $employee->id], $tenant);

    $leaveType = LeaveType::factory()->maternity()->create([
        'tenant_id' => $tenant->id,
        'code' => 'maternity_test',
        'min_notice_days' => 0,
    ]);

    // 120 consecutive calendar days starting a month out (must be in the
    // future for min_notice_days), guaranteed to span multiple months.
    $start = now()->addDays(35)->startOfDay();
    $end = $start->copy()->addDays(119);
    expect((int) $start->diffInDays($end) + 1)->toBe(120);
    expect($start->month)->not->toBe($end->month);

    LeaveBalance::factory()->create([
        'tenant_id' => $tenant->id,
        'employee_id' => $employee->id,
        'leave_type_id' => $leaveType->id,
        'year' => $start->year,
        'entitled_days' => 120,
        'used_days' => 0,
    ]);

    test()->actingAs($user);

    $response = test()->postJson("http://{$tenant->subdomain}.ethr.test/api/v1/leave/request", [
        'leave_type_public_id' => $leaveType->public_id,
        'start_date' => $start->format('Y-m-d'),
        'end_date' => $end->format('Y-m-d'),
    ]);

    $response->assertStatus(201);

    // Labour Proclamation 1156/2019 Art. 88 grants maternity leave as 120
    // consecutive days. It was counted in working days like every other type,
    // about 85 here, so a 120-day balance covered some 170 calendar days
    // (A-Z review E-10). A maternity type counts calendar days.
    $days = (float) $response->json('days');
    expect($days)->toBe(120.0);

    $leaveRequest = LeaveRequest::where('employee_id', $employee->id)->firstOrFail();

    actingAsUser(['role' => UserRole::HR_ADMIN], $tenant);
    test()->putJson("http://{$tenant->subdomain}.ethr.test/api/v1/leave/{$leaveRequest->public_id}/approve")
        ->assertOk();

    $balance = LeaveBalance::where('employee_id', $employee->id)
        ->where('leave_type_id', $leaveType->id)
        ->first();

    expect((float) $balance->used_days)->toBe($days);
});

test('min notice period enforced', function () {
    $tenant = createTenant();
    $employee = Employee::factory()->create(['tenant_id' => $tenant->id]);
    $user = createUser(['role' => UserRole::EMPLOYEE, 'employee_id' => $employee->id], $tenant);
    test()->actingAs($user);

    $leaveType = LeaveType::factory()->create([
        'tenant_id' => $tenant->id,
        'code' => 'notice_test',
        'min_notice_days' => 7,
    ]);

    $start = now()->addDays(2);
    while ($start->isWeekend()) {
        $start->addDay();
    }

    test()->postJson("http://{$tenant->subdomain}.ethr.test/api/v1/leave/request", [
        'leave_type_public_id' => $leaveType->public_id,
        'start_date' => $start->format('Y-m-d'),
        'end_date' => $start->copy()->addDays(2)->format('Y-m-d'),
    ])->assertStatus(422)
        ->assertJsonPath('title', 'Insufficient Notice');
});

// ── Holiday-Aware Day Calculation ──

test('leave day calculator skips weekends', function () {
    $calculator = app(LeaveDayCalculator::class);
    $tenant = createTenant();

    $monday = Carbon::parse('next monday');
    $friday = $monday->copy()->addDays(4);

    $days = $calculator->calculateDays($monday, $friday, $tenant->id);

    expect($days)->toBe(5.0);
});

test('leave day calculator skips holidays', function () {
    $tenant = createTenant();
    $calculator = app(LeaveDayCalculator::class);

    $monday = Carbon::parse('next monday');

    Holiday::factory()->create([
        'tenant_id' => $tenant->id,
        'date' => $monday->copy()->addDay()->format('Y-m-d'),
        'is_active' => true,
    ]);

    $friday = $monday->copy()->addDays(4);
    $days = $calculator->calculateDays($monday, $friday, $tenant->id);

    expect($days)->toBe(4.0);
});

// ── Approval Workflow ──

test('supervisor can approve leave request', function () {
    $tenant = createTenant();
    $supervisorEmployee = Employee::factory()->create(['tenant_id' => $tenant->id]);
    $supervisor = actingAsUser(['role' => UserRole::SUPERVISOR, 'employee_id' => $supervisorEmployee->id], $tenant);

    $employee = Employee::factory()->create(['tenant_id' => $tenant->id, 'supervisor_id' => $supervisorEmployee->id]);
    $leaveType = LeaveType::factory()->create([
        'tenant_id' => $tenant->id,
        'code' => 'approve_test',
    ]);

    $balance = LeaveBalance::factory()->create([
        'tenant_id' => $tenant->id,
        'employee_id' => $employee->id,
        'leave_type_id' => $leaveType->id,
        'year' => now()->year,
        'entitled_days' => 20,
        'pending_days' => 3,
    ]);

    $leaveRequest = LeaveRequest::factory()->create([
        'tenant_id' => $tenant->id,
        'employee_id' => $employee->id,
        'leave_type_id' => $leaveType->id,
        'days' => 3,
        'status' => LeaveStatus::PENDING,
    ]);

    $response = test()->putJson("http://{$tenant->subdomain}.ethr.test/api/v1/leave/{$leaveRequest->public_id}/approve");

    $response->assertOk()
        ->assertJsonPath('status', 'approved');

    $balance->refresh();
    expect((float) $balance->used_days)->toBe(3.0);
    expect((float) $balance->pending_days)->toBe(0.0);
});

test('employee cannot approve leave request', function () {
    $tenant = createTenant();
    $employee = Employee::factory()->create(['tenant_id' => $tenant->id]);
    $user = createUser(['role' => UserRole::EMPLOYEE, 'employee_id' => $employee->id], $tenant);
    test()->actingAs($user);

    $leaveType = LeaveType::factory()->create(['tenant_id' => $tenant->id, 'code' => 'no_approve']);

    $leaveRequest = LeaveRequest::factory()->create([
        'tenant_id' => $tenant->id,
        'employee_id' => $employee->id,
        'leave_type_id' => $leaveType->id,
    ]);

    test()->putJson("http://{$tenant->subdomain}.ethr.test/api/v1/leave/{$leaveRequest->public_id}/approve")
        ->assertForbidden();
});

test('cannot approve non-pending leave request', function () {
    $tenant = createTenant();
    actingAsUser(['role' => UserRole::HR_ADMIN], $tenant);

    $employee = Employee::factory()->create(['tenant_id' => $tenant->id]);
    $leaveType = LeaveType::factory()->create(['tenant_id' => $tenant->id, 'code' => 'already_appr']);

    $leaveRequest = LeaveRequest::factory()->approved()->create([
        'tenant_id' => $tenant->id,
        'employee_id' => $employee->id,
        'leave_type_id' => $leaveType->id,
    ]);

    test()->putJson("http://{$tenant->subdomain}.ethr.test/api/v1/leave/{$leaveRequest->public_id}/approve")
        ->assertStatus(422);
});

// ── Rejection ──

test('supervisor can reject leave with reason', function () {
    $tenant = createTenant();
    $supervisorEmployee = Employee::factory()->create(['tenant_id' => $tenant->id]);
    actingAsUser(['role' => UserRole::SUPERVISOR, 'employee_id' => $supervisorEmployee->id], $tenant);

    $employee = Employee::factory()->create(['tenant_id' => $tenant->id, 'supervisor_id' => $supervisorEmployee->id]);
    $leaveType = LeaveType::factory()->create(['tenant_id' => $tenant->id, 'code' => 'reject_test']);

    $balance = LeaveBalance::factory()->create([
        'tenant_id' => $tenant->id,
        'employee_id' => $employee->id,
        'leave_type_id' => $leaveType->id,
        'year' => now()->year,
        'entitled_days' => 20,
        'pending_days' => 3,
    ]);

    $leaveRequest = LeaveRequest::factory()->create([
        'tenant_id' => $tenant->id,
        'employee_id' => $employee->id,
        'leave_type_id' => $leaveType->id,
        'days' => 3,
        'status' => LeaveStatus::PENDING,
    ]);

    $response = test()->putJson("http://{$tenant->subdomain}.ethr.test/api/v1/leave/{$leaveRequest->public_id}/reject", [
        'reason' => 'Team is understaffed that week',
    ]);

    $response->assertOk()
        ->assertJsonPath('status', 'rejected')
        ->assertJsonPath('rejected_reason', 'Team is understaffed that week');

    $balance->refresh();
    expect((float) $balance->pending_days)->toBe(0.0);
});

test('rejection requires reason', function () {
    $tenant = createTenant();
    actingAsUser(['role' => UserRole::SUPERVISOR], $tenant);

    $employee = Employee::factory()->create(['tenant_id' => $tenant->id]);
    $leaveType = LeaveType::factory()->create(['tenant_id' => $tenant->id, 'code' => 'rej_reason']);

    $leaveRequest = LeaveRequest::factory()->create([
        'tenant_id' => $tenant->id,
        'employee_id' => $employee->id,
        'leave_type_id' => $leaveType->id,
    ]);

    test()->putJson("http://{$tenant->subdomain}.ethr.test/api/v1/leave/{$leaveRequest->public_id}/reject", [])
        ->assertStatus(422);
});

// ── Cancellation ──

test('employee can cancel own pending request', function () {
    $tenant = createTenant();
    $employee = Employee::factory()->create(['tenant_id' => $tenant->id]);
    $user = createUser(['role' => UserRole::EMPLOYEE, 'employee_id' => $employee->id], $tenant);
    test()->actingAs($user);

    $leaveType = LeaveType::factory()->create(['tenant_id' => $tenant->id, 'code' => 'cancel_test']);

    $balance = LeaveBalance::factory()->create([
        'tenant_id' => $tenant->id,
        'employee_id' => $employee->id,
        'leave_type_id' => $leaveType->id,
        'year' => now()->year,
        'entitled_days' => 20,
        'pending_days' => 2,
    ]);

    $leaveRequest = LeaveRequest::factory()->create([
        'tenant_id' => $tenant->id,
        'employee_id' => $employee->id,
        'leave_type_id' => $leaveType->id,
        'days' => 2,
        'status' => LeaveStatus::PENDING,
    ]);

    $response = test()->putJson("http://{$tenant->subdomain}.ethr.test/api/v1/leave/{$leaveRequest->public_id}/cancel");

    $response->assertOk()
        ->assertJsonPath('status', 'cancelled');

    $balance->refresh();
    expect((float) $balance->pending_days)->toBe(0.0);
});

test('employee cannot cancel another employees request', function () {
    $tenant = createTenant();
    $employee1 = Employee::factory()->create(['tenant_id' => $tenant->id]);
    $employee2 = Employee::factory()->create(['tenant_id' => $tenant->id]);
    $user = createUser(['role' => UserRole::EMPLOYEE, 'employee_id' => $employee1->id], $tenant);
    test()->actingAs($user);

    $leaveType = LeaveType::factory()->create(['tenant_id' => $tenant->id, 'code' => 'other_cancel']);

    $leaveRequest = LeaveRequest::factory()->create([
        'tenant_id' => $tenant->id,
        'employee_id' => $employee2->id,
        'leave_type_id' => $leaveType->id,
    ]);

    test()->putJson("http://{$tenant->subdomain}.ethr.test/api/v1/leave/{$leaveRequest->public_id}/cancel")
        ->assertStatus(403);
});

// ── Balance ──

test('employee can view own balance', function () {
    $tenant = createTenant();
    $employee = Employee::factory()->create(['tenant_id' => $tenant->id]);
    $user = createUser(['role' => UserRole::EMPLOYEE, 'employee_id' => $employee->id], $tenant);
    test()->actingAs($user);

    $leaveType = LeaveType::factory()->create(['tenant_id' => $tenant->id, 'code' => 'bal_view']);

    LeaveBalance::factory()->create([
        'tenant_id' => $tenant->id,
        'employee_id' => $employee->id,
        'leave_type_id' => $leaveType->id,
        'year' => now()->year,
        'entitled_days' => 20,
        'used_days' => 5,
    ]);

    $response = test()->getJson("http://{$tenant->subdomain}.ethr.test/api/v1/leave/balance");

    $response->assertOk();
    $data = $response->json();
    expect($data)->toHaveCount(1);
    expect((float) $data[0]['remaining_days'])->toBe(15.0);
});

test('hr admin can view employee balance', function () {
    $tenant = createTenant();
    actingAsUser(['role' => UserRole::HR_ADMIN], $tenant);

    $employee = Employee::factory()->create(['tenant_id' => $tenant->id]);
    $leaveType = LeaveType::factory()->create(['tenant_id' => $tenant->id, 'code' => 'hr_bal']);

    LeaveBalance::factory()->create([
        'tenant_id' => $tenant->id,
        'employee_id' => $employee->id,
        'leave_type_id' => $leaveType->id,
        'year' => now()->year,
        'entitled_days' => 20,
    ]);

    $response = test()->getJson("http://{$tenant->subdomain}.ethr.test/api/v1/leave/balance/{$employee->public_id}");

    $response->assertOk();
});

// K-51 (owner decision 2026-11-08): a supervisor deciding a report's request
// reads the balance it draws on, and nobody else's.
test('a supervisor can view a direct report balance and no one else outside the team', function () {
    $tenant = createTenant();
    $supervisor = Employee::factory()->create(['tenant_id' => $tenant->id]);
    $report = Employee::factory()->create(['tenant_id' => $tenant->id, 'supervisor_id' => $supervisor->id]);
    $stranger = Employee::factory()->create(['tenant_id' => $tenant->id]);
    $leaveType = LeaveType::factory()->create(['tenant_id' => $tenant->id, 'code' => 'sup_bal']);

    LeaveBalance::factory()->create([
        'tenant_id' => $tenant->id,
        'employee_id' => $report->id,
        'leave_type_id' => $leaveType->id,
        'year' => now()->year,
        'entitled_days' => 20,
    ]);

    actingAsUser(['role' => UserRole::SUPERVISOR, 'employee_id' => $supervisor->id], $tenant);
    $base = "http://{$tenant->subdomain}.ethr.test/api/v1/leave/balance";

    test()->getJson("{$base}/{$report->public_id}")->assertOk()->assertJsonCount(1);
    test()->getJson("{$base}/{$stranger->public_id}")->assertForbidden();
    test()->getJson("{$base}/{$supervisor->public_id}")->assertOk();
});

test('an employee can read only their own balance by id', function () {
    $tenant = createTenant();
    $self = Employee::factory()->create(['tenant_id' => $tenant->id]);
    $colleague = Employee::factory()->create(['tenant_id' => $tenant->id]);

    actingAsUser(['role' => UserRole::EMPLOYEE, 'employee_id' => $self->id], $tenant);
    $base = "http://{$tenant->subdomain}.ethr.test/api/v1/leave/balance";

    test()->getJson("{$base}/{$self->public_id}")->assertOk();
    test()->getJson("{$base}/{$colleague->public_id}")->assertForbidden();
});

// ── Balance Service ──

// LeaveBalanceService::calculateBalance() had no caller (audit B2); the live
// path is LeaveBalance::remainingDays(), read by LeaveRequestController.
test('a leave balance\'s remaining days are entitled plus carried, less used and pending', function () {
    $tenant = createTenant();
    $employee = Employee::factory()->create(['tenant_id' => $tenant->id]);
    $leaveType = LeaveType::factory()->create(['tenant_id' => $tenant->id, 'code' => 'calc_test']);

    $balance = LeaveBalance::factory()->create([
        'tenant_id' => $tenant->id,
        'employee_id' => $employee->id,
        'leave_type_id' => $leaveType->id,
        'year' => now()->year,
        'entitled_days' => 20,
        'used_days' => 5,
        'carried_days' => 3,
        'pending_days' => 2,
    ]);

    expect($balance->remainingDays())->toBe(16.0);
});

test('monthly accrual adds correct amount', function () {
    Carbon::setTestNow(Carbon::create(2026, 1, 15));

    $tenant = createTenant();
    $employee = Employee::factory()->create(['tenant_id' => $tenant->id, 'gender' => 'male']);

    $leaveType = LeaveType::factory()->monthly()->create([
        'tenant_id' => $tenant->id,
        'code' => 'monthly_accrual',
        'default_days' => 12,
    ]);

    $service = app(LeaveBalanceService::class);
    $accrued = $service->accrueMonthly($tenant->id);

    expect($accrued)->toBe(1);

    $balance = LeaveBalance::where('employee_id', $employee->id)
        ->where('leave_type_id', $leaveType->id)
        ->first();
    expect((float) $balance->entitled_days)->toBe(1.0);
});

test('carry forward respects max carry days', function () {
    $tenant = createTenant();
    $employee = Employee::factory()->create(['tenant_id' => $tenant->id]);

    $leaveType = LeaveType::factory()->withCarryForward(5.0)->create([
        'tenant_id' => $tenant->id,
        'code' => 'carry_fwd',
    ]);

    LeaveBalance::factory()->create([
        'tenant_id' => $tenant->id,
        'employee_id' => $employee->id,
        'leave_type_id' => $leaveType->id,
        'year' => 2025,
        'entitled_days' => 20,
        'used_days' => 12,
    ]);

    $service = app(LeaveBalanceService::class);
    $carried = $service->carryForward($tenant->id, 2025, 2026);

    expect($carried)->toBe(1);

    $newBalance = LeaveBalance::where('employee_id', $employee->id)
        ->where('leave_type_id', $leaveType->id)
        ->where('year', 2026)
        ->first();

    expect((float) $newBalance->carried_days)->toBe(5.0);
});

// ── My Leaves ──

test('employee can view own leave requests', function () {
    $tenant = createTenant();
    $employee = Employee::factory()->create(['tenant_id' => $tenant->id]);
    $user = createUser(['role' => UserRole::EMPLOYEE, 'employee_id' => $employee->id], $tenant);
    test()->actingAs($user);

    $leaveType = LeaveType::factory()->create(['tenant_id' => $tenant->id, 'code' => 'my_leaves']);

    LeaveRequest::factory()->count(3)->create([
        'tenant_id' => $tenant->id,
        'employee_id' => $employee->id,
        'leave_type_id' => $leaveType->id,
    ]);

    $response = test()->getJson("http://{$tenant->subdomain}.ethr.test/api/v1/leave/my");

    $response->assertOk()
        ->assertJsonCount(3, 'data');
});

// ── Team Leaves ──

test('supervisor can view team leave requests', function () {
    $tenant = createTenant();
    $supervisorEmployee = Employee::factory()->create(['tenant_id' => $tenant->id]);
    $supervisor = createUser(['role' => UserRole::SUPERVISOR, 'employee_id' => $supervisorEmployee->id], $tenant);
    test()->actingAs($supervisor);

    $subordinate = Employee::factory()->create([
        'tenant_id' => $tenant->id,
        'supervisor_id' => $supervisorEmployee->id,
    ]);

    $leaveType = LeaveType::factory()->create(['tenant_id' => $tenant->id, 'code' => 'team_view']);

    LeaveRequest::factory()->count(2)->create([
        'tenant_id' => $tenant->id,
        'employee_id' => $subordinate->id,
        'leave_type_id' => $leaveType->id,
    ]);

    $response = test()->getJson("http://{$tenant->subdomain}.ethr.test/api/v1/leave/team");

    $response->assertOk()
        ->assertJsonCount(2, 'data');
});

test('employee cannot view team leaves', function () {
    $tenant = createTenant();
    $employee = Employee::factory()->create(['tenant_id' => $tenant->id]);
    $user = createUser(['role' => UserRole::EMPLOYEE, 'employee_id' => $employee->id], $tenant);
    test()->actingAs($user);

    test()->getJson("http://{$tenant->subdomain}.ethr.test/api/v1/leave/team")
        ->assertForbidden();
});

// ── Audit Logging ──

test('leave approval is audit logged', function () {
    $tenant = createTenant();
    $supervisorEmployee = Employee::factory()->create(['tenant_id' => $tenant->id]);
    actingAsUser(['role' => UserRole::SUPERVISOR, 'employee_id' => $supervisorEmployee->id], $tenant);

    $employee = Employee::factory()->create(['tenant_id' => $tenant->id, 'supervisor_id' => $supervisorEmployee->id]);
    $leaveType = LeaveType::factory()->create(['tenant_id' => $tenant->id, 'code' => 'audit_appr']);

    LeaveBalance::factory()->create([
        'tenant_id' => $tenant->id,
        'employee_id' => $employee->id,
        'leave_type_id' => $leaveType->id,
        'year' => now()->year,
        'entitled_days' => 20,
        'pending_days' => 3,
    ]);

    $leaveRequest = LeaveRequest::factory()->create([
        'tenant_id' => $tenant->id,
        'employee_id' => $employee->id,
        'leave_type_id' => $leaveType->id,
        'days' => 3,
    ]);

    test()->putJson("http://{$tenant->subdomain}.ethr.test/api/v1/leave/{$leaveRequest->public_id}/approve")
        ->assertOk();

    $this->assertDatabaseHas('audit_log', [
        'action' => 'leave.approved',
    ]);
});

// ── Tenant Isolation ──

test('leave types are isolated per tenant', function () {
    $tenant1 = createTenant(['subdomain' => 'alpha']);
    $tenant2 = createTenant(['subdomain' => 'beta']);

    LeaveType::factory()->create(['tenant_id' => $tenant1->id, 'code' => 'iso_a']);
    LeaveType::factory()->create(['tenant_id' => $tenant1->id, 'code' => 'iso_b']);
    LeaveType::factory()->create(['tenant_id' => $tenant2->id, 'code' => 'iso_c']);

    $employee = Employee::factory()->create(['tenant_id' => $tenant1->id]);
    $user1 = createUser(['role' => UserRole::EMPLOYEE, 'employee_id' => $employee->id], $tenant1);
    test()->actingAs($user1);

    $response = test()->getJson('http://alpha.ethr.test/api/v1/leave-types');

    $response->assertOk()
        ->assertJsonCount(2, 'data');
});

// ── Authentication ──

test('leave request requires authentication', function () {
    $tenant = createTenant(['subdomain' => 'authtest']);

    test()->postJson('http://authtest.ethr.test/api/v1/leave/request', [])
        ->assertUnauthorized();
});

test('leave types require authentication', function () {
    $tenant = createTenant(['subdomain' => 'authtest']);

    test()->getJson('http://authtest.ethr.test/api/v1/leave-types')
        ->assertUnauthorized();
});

// ── Leave Request detail (show) ──

test('employee can view their own leave request', function () {
    $tenant = createTenant();
    $employee = Employee::factory()->create(['tenant_id' => $tenant->id]);
    $user = createUser(['role' => UserRole::EMPLOYEE, 'employee_id' => $employee->id], $tenant);
    test()->actingAs($user);

    $leaveType = LeaveType::factory()->create(['tenant_id' => $tenant->id]);
    $leaveRequest = LeaveRequest::factory()->create([
        'tenant_id' => $tenant->id,
        'employee_id' => $employee->id,
        'leave_type_id' => $leaveType->id,
    ]);

    test()->getJson("http://{$tenant->subdomain}.ethr.test/api/v1/leave/{$leaveRequest->public_id}")
        ->assertOk()
        ->assertJsonPath('public_id', $leaveRequest->public_id)
        ->assertJsonMissingPath('id');
});

test('employee cannot view another employees leave request', function () {
    $tenant = createTenant();
    $mine = Employee::factory()->create(['tenant_id' => $tenant->id]);
    $other = Employee::factory()->create(['tenant_id' => $tenant->id]);
    $user = createUser(['role' => UserRole::EMPLOYEE, 'employee_id' => $mine->id], $tenant);
    test()->actingAs($user);

    $leaveType = LeaveType::factory()->create(['tenant_id' => $tenant->id]);
    $leaveRequest = LeaveRequest::factory()->create([
        'tenant_id' => $tenant->id,
        'employee_id' => $other->id,
        'leave_type_id' => $leaveType->id,
    ]);

    test()->getJson("http://{$tenant->subdomain}.ethr.test/api/v1/leave/{$leaveRequest->public_id}")
        ->assertStatus(403);
});

test('hr admin can view any leave request', function () {
    $tenant = createTenant();
    actingAsUser(['role' => UserRole::HR_ADMIN], $tenant);

    $employee = Employee::factory()->create(['tenant_id' => $tenant->id]);
    $leaveType = LeaveType::factory()->create(['tenant_id' => $tenant->id]);
    $leaveRequest = LeaveRequest::factory()->create([
        'tenant_id' => $tenant->id,
        'employee_id' => $employee->id,
        'leave_type_id' => $leaveType->id,
    ]);

    test()->getJson("http://{$tenant->subdomain}.ethr.test/api/v1/leave/{$leaveRequest->public_id}")
        ->assertOk()
        ->assertJsonPath('public_id', $leaveRequest->public_id);
});
