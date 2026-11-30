<?php

declare(strict_types=1);

use App\Enums\LeaveStatus;
use App\Enums\UserRole;
use App\Models\Employee;
use App\Models\LeaveBalance;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use Carbon\Carbon;

/*
 * LVR-CARRY-05, ruled 2026-11-30 (reading B): pending days on the last day of
 * the year reduce what is carried; a rejection, a cancellation or a recall of
 * that year's leave that comes after day 7 still moves the carry, which is
 * raised and never lowered. An approval moves pending to used and changes
 * nothing. Only the year just ended is recomputed.
 *
 * The first-week run is simulated by writing the 2026 row's carried_days the
 * way it would have: 11 for 16 entitled less 5 pending.
 */

function carryLateSetup(int $cap = 16, int $carried2026 = 11): array
{
    Carbon::setTestNow(Carbon::parse('2026-01-10 09:00:00', 'UTC'));

    $tenant = createTenant();
    $hr = createUser(['role' => UserRole::HR_ADMIN], $tenant);
    $employee = Employee::factory()->create(['tenant_id' => $tenant->id, 'hire_date' => '2020-01-01', 'status' => 'confirmed']);
    $person = createUser(['role' => UserRole::EMPLOYEE, 'employee_id' => $employee->id], $tenant);
    $type = LeaveType::factory()->create([
        'tenant_id' => $tenant->id, 'code' => 'annual_c', 'default_days' => 16, 'is_paid' => true,
        'carry_forward' => true, 'max_carry_days' => $cap, 'is_active' => true,
    ]);

    $balance = fn (int $year, float $entitled, float $used, float $carried, float $pending): LeaveBalance => LeaveBalance::query()->create([
        'tenant_id' => $tenant->id, 'employee_id' => $employee->id, 'leave_type_id' => $type->id,
        'year' => $year, 'entitled_days' => $entitled, 'used_days' => $used, 'carried_days' => $carried, 'pending_days' => $pending,
    ]);

    return [$tenant, $hr, $employee, $person, $type, $balance, $carried2026];
}

function carryLateRequest($tenant, $employee, $type, LeaveStatus $status, string $from = '2025-12-22', string $to = '2025-12-26'): LeaveRequest
{
    return LeaveRequest::factory()->create([
        'tenant_id' => $tenant->id, 'employee_id' => $employee->id, 'leave_type_id' => $type->id,
        'start_date' => $from, 'end_date' => $to, 'days' => 5, 'status' => $status, 'approved_by' => [],
    ]);
}

function carryLateUrl($tenant, LeaveRequest $leave, string $action): string
{
    return "http://{$tenant->subdomain}.ethr.test/api/v1/leave/{$leave->public_id}/{$action}";
}

function carriedInto2026($employee, $type): float
{
    return (float) LeaveBalance::query()
        ->where('employee_id', $employee->id)->where('leave_type_id', $type->id)->where('year', 2026)
        ->value('carried_days');
}

afterEach(fn () => Carbon::setTestNow());

it('raises the carry when a rejection comes after the first week', function () {
    [$tenant, $hr, $employee, , $type, $balance, $carried] = carryLateSetup();
    $balance(2025, 16, 0, 0, 5);
    $balance(2026, 0, 0, $carried, 0);
    $leave = carryLateRequest($tenant, $employee, $type, LeaveStatus::PENDING);

    test()->actingAs($hr)->putJson(carryLateUrl($tenant, $leave, 'reject'), ['reason' => 'Busy period'])->assertOk();

    expect(carriedInto2026($employee, $type))->toBe(16.0);
});

it('raises the carry when the employee cancels a pending request after the first week', function () {
    [$tenant, , $employee, $person, $type, $balance, $carried] = carryLateSetup();
    $balance(2025, 16, 0, 0, 5);
    $balance(2026, 0, 0, $carried, 0);
    $leave = carryLateRequest($tenant, $employee, $type, LeaveStatus::PENDING);

    test()->actingAs($person)->putJson(carryLateUrl($tenant, $leave, 'cancel'), [])->assertOk();

    expect(carriedInto2026($employee, $type))->toBe(16.0)
        ->and((float) LeaveBalance::query()->where('employee_id', $employee->id)->where('year', 2025)->value('pending_days'))->toBe(0.0);
});

it('raises the carry, within the cap, when HR recalls approved leave of the year that ended', function () {
    [$tenant, $hr, $employee, , $type, $balance, $carried] = carryLateSetup(cap: 14);
    $balance(2025, 16, 5, 0, 0);
    $balance(2026, 0, 0, $carried, 0);
    $leave = carryLateRequest($tenant, $employee, $type, LeaveStatus::APPROVED);

    test()->actingAs($hr)->putJson(carryLateUrl($tenant, $leave, 'recall'), ['reason' => 'Trip called off'])->assertOk();

    expect(carriedInto2026($employee, $type))->toBe(14.0);
});

it('leaves the carry as it is when the request is approved', function () {
    [$tenant, $hr, $employee, , $type, $balance, $carried] = carryLateSetup();
    $balance(2025, 16, 0, 0, 5);
    $balance(2026, 0, 0, $carried, 0);
    $leave = carryLateRequest($tenant, $employee, $type, LeaveStatus::PENDING);

    test()->actingAs($hr)->putJson(carryLateUrl($tenant, $leave, 'approve'), [])->assertOk();

    expect(carriedInto2026($employee, $type))->toBe(11.0);
});

it('changes nothing for a request two years back', function () {
    [$tenant, $hr, $employee, , $type, $balance] = carryLateSetup();
    $balance(2024, 16, 0, 0, 5);
    $balance(2025, 0, 0, 3, 0);
    $balance(2026, 0, 0, 11, 0);
    $leave = carryLateRequest($tenant, $employee, $type, LeaveStatus::PENDING, '2024-12-23', '2024-12-27');

    test()->actingAs($hr)->putJson(carryLateUrl($tenant, $leave, 'reject'), ['reason' => 'Busy period'])->assertOk();

    $carried = fn (int $year): float => (float) LeaveBalance::query()
        ->where('employee_id', $employee->id)->where('year', $year)->value('carried_days');
    expect($carried(2025))->toBe(3.0)->and($carried(2026))->toBe(11.0);
});

it('never lowers a carry that is already higher than the recomputed figure', function () {
    [$tenant, $hr, $employee, , $type, $balance] = carryLateSetup();
    $balance(2025, 16, 0, 0, 5);
    $balance(2026, 0, 0, 20, 0);
    $leave = carryLateRequest($tenant, $employee, $type, LeaveStatus::PENDING);

    test()->actingAs($hr)->putJson(carryLateUrl($tenant, $leave, 'reject'), ['reason' => 'Busy period'])->assertOk();

    expect(carriedInto2026($employee, $type))->toBe(20.0);
});

it('does nothing for a type that does not carry forward', function () {
    [$tenant, $hr, $employee, , $type, $balance, $carried] = carryLateSetup();
    $type->update(['carry_forward' => false]);
    $balance(2025, 16, 0, 0, 5);
    $balance(2026, 0, 0, $carried, 0);
    $leave = carryLateRequest($tenant, $employee, $type, LeaveStatus::PENDING);

    test()->actingAs($hr)->putJson(carryLateUrl($tenant, $leave, 'reject'), ['reason' => 'Busy period'])->assertOk();

    expect(carriedInto2026($employee, $type))->toBe(11.0);
});
