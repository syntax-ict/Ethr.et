<?php

declare(strict_types=1);

use App\Enums\AccrualType;
use App\Enums\LeaveStatus;
use App\Enums\UserRole;
use App\Models\Employee;
use App\Models\LeaveBalance;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Services\Leave\LeaveRecallService;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/*
 * LVR-CARRY-05, ruled 2026-11-30 (reading B): pending days on the last day of
 * the year reduce what is carried; a rejection, a cancellation or a recall of a
 * request charged to the year just ended, after the first week, raises the
 * carry into the current year, inside the decision's own transaction. The
 * recompute only raises: the first-week run still assigns and an import still
 * replaces. Only the year just ended is recomputed.
 *
 * The first-week run is simulated by writing the new year's carried_days the
 * way it would have: 11 for 16 entitled less 5 pending.
 */

/**
 * @return array{now: string, old: int, new: int, from: string, to: string}
 */
function carryLateCalendar(string $leaveYear): array
{
    // Gregorian: 10 January 2026, the year just ended is 2025. Ethiopian: 10 October 2026,
    // 29 days into Ethiopian 2019 (it began on 11 September), so the year just ended is 2018.
    return $leaveYear === 'ethiopian'
        ? ['now' => '2026-10-10 09:00:00', 'old' => 2018, 'new' => 2019, 'from' => '2026-08-10', 'to' => '2026-08-14']
        : ['now' => '2026-01-10 09:00:00', 'old' => 2025, 'new' => 2026, 'from' => '2025-12-22', 'to' => '2025-12-26'];
}

function carryLateSetup(int $cap = 16, string $leaveYear = 'gregorian', AccrualType $accrual = AccrualType::ANNUAL): array
{
    $cal = carryLateCalendar($leaveYear);
    Carbon::setTestNow(Carbon::parse($cal['now'], 'UTC'));

    $tenant = createTenant(['settings' => ['leave_year' => $leaveYear]]);
    $hr = createUser(['role' => UserRole::HR_ADMIN], $tenant);
    $employee = Employee::factory()->create(['tenant_id' => $tenant->id, 'hire_date' => '2020-01-01', 'status' => 'confirmed']);
    $person = createUser(['role' => UserRole::EMPLOYEE, 'employee_id' => $employee->id], $tenant);
    $type = LeaveType::factory()->create([
        'tenant_id' => $tenant->id, 'code' => 'annual_c', 'default_days' => 16, 'is_paid' => true,
        'carry_forward' => true, 'max_carry_days' => $cap, 'is_active' => true, 'accrual_type' => $accrual,
    ]);

    $balance = fn (int $year, float $entitled, float $used, float $carried, float $pending): LeaveBalance => LeaveBalance::query()->create([
        'tenant_id' => $tenant->id, 'employee_id' => $employee->id, 'leave_type_id' => $type->id,
        'year' => $year, 'entitled_days' => $entitled, 'used_days' => $used, 'carried_days' => $carried, 'pending_days' => $pending,
    ]);

    return [$tenant, $hr, $employee, $person, $type, $balance, $cal];
}

function carryLateRequest($tenant, $employee, $type, LeaveStatus $status, string $from, string $to, float $days = 5): LeaveRequest
{
    return LeaveRequest::factory()->create([
        'tenant_id' => $tenant->id, 'employee_id' => $employee->id, 'leave_type_id' => $type->id,
        'start_date' => $from, 'end_date' => $to, 'days' => $days, 'status' => $status, 'approved_by' => [],
    ]);
}

function carryLateUrl($tenant, LeaveRequest $leave, string $action): string
{
    return "http://{$tenant->subdomain}.ethr.test/api/v1/leave/{$leave->public_id}/{$action}";
}

function carryLateRow($employee, $type, int $year): ?LeaveBalance
{
    return LeaveBalance::query()
        ->where('employee_id', $employee->id)->where('leave_type_id', $type->id)->where('year', $year)
        ->first();
}

function carryLateCarried($employee, $type, int $year): float
{
    return (float) carryLateRow($employee, $type, $year)?->carried_days;
}

function carryLateFailOnCarryWrite(): void
{
    DB::listen(function ($query) {
        if (str_starts_with(strtolower($query->sql), 'update') && str_contains($query->sql, 'carried_days')) {
            throw new RuntimeException('the raise failed');
        }
    });
}

afterEach(fn () => Carbon::setTestNow());

it('raises the carry when a rejection comes after the first week', function () {
    [$tenant, $hr, $employee, , $type, $balance, $cal] = carryLateSetup();
    $balance($cal['old'], 16, 0, 0, 5);
    $balance($cal['new'], 0, 0, 11, 0);
    $leave = carryLateRequest($tenant, $employee, $type, LeaveStatus::PENDING, $cal['from'], $cal['to']);

    test()->actingAs($hr)->putJson(carryLateUrl($tenant, $leave, 'reject'), ['reason' => 'Busy period'])->assertOk();

    expect(carryLateCarried($employee, $type, $cal['new']))->toBe(16.0);
});

it('counts the imported excess of the year that ended in the carry a rejection raises', function () {
    [$tenant, $hr, $employee, , $type, $balance, $cal] = carryLateSetup(cap: 30);
    // Remaining once the 5 pending days are back: 10 entitled + 6 kept from an import = 16.
    $old = $balance($cal['old'], 10, 0, 0, 5);
    $old->update(['imported_excess_days' => 6]);
    $balance($cal['new'], 0, 0, 11, 0);
    $leave = carryLateRequest($tenant, $employee, $type, LeaveStatus::PENDING, $cal['from'], $cal['to']);

    test()->actingAs($hr)->putJson(carryLateUrl($tenant, $leave, 'reject'), ['reason' => 'Busy period'])->assertOk();

    expect(carryLateCarried($employee, $type, $cal['new']))->toBe(16.0)
        ->and((float) carryLateRow($employee, $type, $cal['new'])->imported_excess_days)->toBe(0.0)
        ->and((float) carryLateRow($employee, $type, $cal['old'])->imported_excess_days)->toBe(6.0);
});

it('plans and raises a carry from an old year whose only days are an imported excess', function () {
    [$tenant, $hr, $employee, , $type, $balance, $cal] = carryLateSetup();
    // Entitled 0, excess 5, pending 5: nothing remains until the rejection gives the 5 days back.
    $balance($cal['old'], 0, 0, 0, 5)->update(['imported_excess_days' => 5]);
    $leave = carryLateRequest($tenant, $employee, $type, LeaveStatus::PENDING, $cal['from'], $cal['to']);

    test()->actingAs($hr)->putJson(carryLateUrl($tenant, $leave, 'reject'), ['reason' => 'Busy period'])->assertOk();

    expect(carryLateRow($employee, $type, $cal['new']))->not->toBeNull()
        ->and(carryLateCarried($employee, $type, $cal['new']))->toBe(5.0);
});

it('raises the carry when the employee cancels a pending request after the first week', function () {
    [$tenant, , $employee, $person, $type, $balance, $cal] = carryLateSetup();
    $balance($cal['old'], 16, 0, 0, 5);
    $balance($cal['new'], 0, 0, 11, 0);
    $leave = carryLateRequest($tenant, $employee, $type, LeaveStatus::PENDING, $cal['from'], $cal['to']);

    test()->actingAs($person)->putJson(carryLateUrl($tenant, $leave, 'cancel'), [])->assertOk();

    expect(carryLateCarried($employee, $type, $cal['new']))->toBe(16.0)
        ->and((float) carryLateRow($employee, $type, $cal['old'])->pending_days)->toBe(0.0);
});

it('raises the carry, within the cap, when HR recalls approved leave of the year that ended', function () {
    [$tenant, $hr, $employee, , $type, $balance, $cal] = carryLateSetup(cap: 14);
    $balance($cal['old'], 16, 5, 0, 0);
    $balance($cal['new'], 0, 0, 11, 0);
    $leave = carryLateRequest($tenant, $employee, $type, LeaveStatus::APPROVED, $cal['from'], $cal['to']);

    test()->actingAs($hr)->putJson(carryLateUrl($tenant, $leave, 'recall'), ['reason' => 'Trip called off'])->assertOk();

    expect(carryLateCarried($employee, $type, $cal['new']))->toBe(14.0);
});

it('raises the carry by what a partial recall frees', function () {
    [$tenant, $hr, $employee, , $type, $balance, $cal] = carryLateSetup();
    $balance($cal['old'], 16, 5, 0, 0);
    $balance($cal['new'], 0, 0, 11, 0);
    // Monday to Friday; HR ends it on the Tuesday, so some days are kept and the rest come back.
    $leave = carryLateRequest($tenant, $employee, $type, LeaveStatus::APPROVED, $cal['from'], $cal['to']);
    $kept = app(LeaveRecallService::class)->daysUntil($leave, Carbon::parse('2025-12-23'));

    test()->actingAs($hr)->putJson(carryLateUrl($tenant, $leave, 'recall'), ['end_date' => '2025-12-23', 'reason' => 'Came back early'])->assertOk();

    expect($kept)->toBeLessThan(5.0)
        ->and(carryLateCarried($employee, $type, $cal['new']))->toBe(round(11 + (5 - $kept), 1));
});

it('raises the carry for a type that accrues monthly', function () {
    [$tenant, $hr, $employee, , $type, $balance, $cal] = carryLateSetup(accrual: AccrualType::MONTHLY);
    $balance($cal['old'], 16, 0, 0, 5);
    $balance($cal['new'], 1.3, 0, 11, 0);
    $leave = carryLateRequest($tenant, $employee, $type, LeaveStatus::PENDING, $cal['from'], $cal['to']);

    test()->actingAs($hr)->putJson(carryLateUrl($tenant, $leave, 'reject'), ['reason' => 'Busy period'])->assertOk();

    expect(carryLateCarried($employee, $type, $cal['new']))->toBe(16.0);
});

it('raises the carry on the Ethiopian leave year for a request of the year just ended', function () {
    [$tenant, $hr, $employee, , $type, $balance, $cal] = carryLateSetup(leaveYear: 'ethiopian');
    $balance($cal['old'], 16, 0, 0, 5);
    $balance($cal['new'], 0, 0, 11, 0);
    $leave = carryLateRequest($tenant, $employee, $type, LeaveStatus::PENDING, $cal['from'], $cal['to']);

    test()->actingAs($hr)->putJson(carryLateUrl($tenant, $leave, 'reject'), ['reason' => 'Busy period'])->assertOk();

    expect(carryLateCarried($employee, $type, 2019))->toBe(16.0);
});

it('changes nothing on the Ethiopian leave year for a request of the current year', function () {
    [$tenant, $hr, $employee, , $type, $balance] = carryLateSetup(leaveYear: 'ethiopian');
    $balance(2019, 16, 0, 0, 5);
    $leave = carryLateRequest($tenant, $employee, $type, LeaveStatus::PENDING, '2026-10-05', '2026-10-09');

    test()->actingAs($hr)->putJson(carryLateUrl($tenant, $leave, 'reject'), ['reason' => 'Busy period'])->assertOk();

    expect(carryLateRow($employee, $type, 2020))->toBeNull()
        ->and((float) carryLateRow($employee, $type, 2019)->pending_days)->toBe(0.0);
});

it('creates the next year\'s row when a rejection has to carry into a year with none', function () {
    [$tenant, $hr, $employee, , $type, $balance, $cal] = carryLateSetup();
    $balance($cal['old'], 16, 0, 0, 5);
    $leave = carryLateRequest($tenant, $employee, $type, LeaveStatus::PENDING, $cal['from'], $cal['to']);

    expect(carryLateRow($employee, $type, $cal['new']))->toBeNull();

    test()->actingAs($hr)->putJson(carryLateUrl($tenant, $leave, 'reject'), ['reason' => 'Busy period'])->assertOk();

    expect(carryLateCarried($employee, $type, $cal['new']))->toBe(16.0);
});

it('creates no next-year row when nothing would remain to carry', function () {
    [$tenant, $hr, $employee, , $type, $balance, $cal] = carryLateSetup();
    $balance($cal['old'], 16, 16, 0, 5);
    $leave = carryLateRequest($tenant, $employee, $type, LeaveStatus::PENDING, $cal['from'], $cal['to']);

    test()->actingAs($hr)->putJson(carryLateUrl($tenant, $leave, 'reject'), ['reason' => 'Busy period'])->assertOk();

    expect(carryLateRow($employee, $type, $cal['new']))->toBeNull();
});

it('leaves another organisation\'s balances untouched', function () {
    [, , $employeeB, , , $balanceB, $cal] = carryLateSetup();
    $balanceB($cal['old'], 16, 0, 0, 5);
    $balanceB($cal['new'], 0, 0, 11, 0);

    [$tenant, $hr, $employee, , $type, $balance] = carryLateSetup();
    $balance($cal['old'], 16, 0, 0, 5);
    $balance($cal['new'], 0, 0, 11, 0);
    $leave = carryLateRequest($tenant, $employee, $type, LeaveStatus::PENDING, $cal['from'], $cal['to']);

    test()->actingAs($hr)->putJson(carryLateUrl($tenant, $leave, 'reject'), ['reason' => 'Busy period'])->assertOk();

    expect(carryLateCarried($employee, $type, $cal['new']))->toBe(16.0)
        ->and((float) DB::table('leave_balances')->where('employee_id', $employeeB->id)->where('year', $cal['new'])->value('carried_days'))->toBe(11.0)
        ->and((float) DB::table('leave_balances')->where('employee_id', $employeeB->id)->where('year', $cal['old'])->value('pending_days'))->toBe(5.0);
});

it('never lowers a carry that is already higher than the recomputed figure', function () {
    [$tenant, $hr, $employee, , $type, $balance, $cal] = carryLateSetup();
    $balance($cal['old'], 16, 0, 0, 5);
    $balance($cal['new'], 0, 0, 20, 0);
    $leave = carryLateRequest($tenant, $employee, $type, LeaveStatus::PENDING, $cal['from'], $cal['to']);

    test()->actingAs($hr)->putJson(carryLateUrl($tenant, $leave, 'reject'), ['reason' => 'Busy period'])->assertOk();

    expect(carryLateCarried($employee, $type, $cal['new']))->toBe(20.0);
});

it('changes nothing for a request two years back', function () {
    [$tenant, $hr, $employee, , $type, $balance] = carryLateSetup();
    $balance(2024, 16, 0, 0, 5);
    $balance(2025, 0, 0, 3, 0);
    $balance(2026, 0, 0, 11, 0);
    $leave = carryLateRequest($tenant, $employee, $type, LeaveStatus::PENDING, '2024-12-23', '2024-12-27');

    test()->actingAs($hr)->putJson(carryLateUrl($tenant, $leave, 'reject'), ['reason' => 'Busy period'])->assertOk();

    expect(carryLateCarried($employee, $type, 2025))->toBe(3.0)
        ->and(carryLateCarried($employee, $type, 2026))->toBe(11.0);
});

it('does nothing for a type that does not carry forward', function () {
    [$tenant, $hr, $employee, , $type, $balance, $cal] = carryLateSetup();
    $type->update(['carry_forward' => false]);
    $balance($cal['old'], 16, 0, 0, 5);
    $balance($cal['new'], 0, 0, 11, 0);
    $leave = carryLateRequest($tenant, $employee, $type, LeaveStatus::PENDING, $cal['from'], $cal['to']);

    test()->actingAs($hr)->putJson(carryLateUrl($tenant, $leave, 'reject'), ['reason' => 'Busy period'])->assertOk();

    expect(carryLateCarried($employee, $type, $cal['new']))->toBe(11.0);
});

it('writes nothing to the next year\'s carry when a request is approved', function () {
    [$tenant, $hr, $employee, , $type, $balance, $cal] = carryLateSetup();
    $balance($cal['old'], 16, 0, 0, 5);
    $balance($cal['new'], 0, 0, 11, 0);
    $leave = carryLateRequest($tenant, $employee, $type, LeaveStatus::PENDING, $cal['from'], $cal['to']);

    // Approval moves pending to used and leaves remaining as it was; a write of
    // carried_days during it would mean the approval path touches the carry.
    $writes = [];
    DB::listen(function ($query) use (&$writes) {
        if (str_starts_with(strtolower($query->sql), 'update') && str_contains($query->sql, 'carried_days')) {
            $writes[] = $query->sql;
        }
    });

    test()->actingAs($hr)->putJson(carryLateUrl($tenant, $leave, 'approve'), [])->assertOk();

    expect($writes)->toBe([])
        ->and(carryLateCarried($employee, $type, $cal['new']))->toBe(11.0);
});

it('rolls the rejection back when the raise of the carry fails', function () {
    [$tenant, $hr, $employee, , $type, $balance, $cal] = carryLateSetup();
    $old = $balance($cal['old'], 16, 0, 0, 5);
    $balance($cal['new'], 0, 0, 11, 0);
    $leave = carryLateRequest($tenant, $employee, $type, LeaveStatus::PENDING, $cal['from'], $cal['to']);
    carryLateFailOnCarryWrite();

    test()->actingAs($hr)->putJson(carryLateUrl($tenant, $leave, 'reject'), ['reason' => 'Busy period'])->assertStatus(500);

    expect($leave->fresh()->status)->toBe(LeaveStatus::PENDING)
        ->and((float) $old->fresh()->pending_days)->toBe(5.0)
        ->and(carryLateCarried($employee, $type, $cal['new']))->toBe(11.0);
});

it('rolls the cancellation back when the raise of the carry fails', function () {
    [$tenant, , $employee, $person, $type, $balance, $cal] = carryLateSetup();
    $old = $balance($cal['old'], 16, 0, 0, 5);
    $balance($cal['new'], 0, 0, 11, 0);
    $leave = carryLateRequest($tenant, $employee, $type, LeaveStatus::PENDING, $cal['from'], $cal['to']);
    carryLateFailOnCarryWrite();

    test()->actingAs($person)->putJson(carryLateUrl($tenant, $leave, 'cancel'), [])->assertStatus(500);

    expect($leave->fresh()->status)->toBe(LeaveStatus::PENDING)
        ->and((float) $old->fresh()->pending_days)->toBe(5.0);
});

it('rolls the recall back when the raise of the carry fails', function () {
    [$tenant, $hr, $employee, , $type, $balance, $cal] = carryLateSetup();
    $old = $balance($cal['old'], 16, 5, 0, 0);
    $balance($cal['new'], 0, 0, 11, 0);
    $leave = carryLateRequest($tenant, $employee, $type, LeaveStatus::APPROVED, $cal['from'], $cal['to']);
    carryLateFailOnCarryWrite();

    test()->actingAs($hr)->putJson(carryLateUrl($tenant, $leave, 'recall'), ['reason' => 'Trip called off'])->assertStatus(500);

    expect($leave->fresh()->status)->toBe(LeaveStatus::APPROVED)
        ->and((float) $old->fresh()->used_days)->toBe(5.0);
});
