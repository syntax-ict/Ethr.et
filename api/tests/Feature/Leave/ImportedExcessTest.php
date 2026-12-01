<?php

declare(strict_types=1);

use App\Http\Resources\KioskLeaveBalanceResource;
use App\Http\Resources\LeaveBalanceResource;
use App\Models\Employee;
use App\Models\LeaveBalance;
use App\Models\LeaveType;
use App\Services\Leave\LeaveYear;
use App\Services\Migration\AdditionUse;

/*
 * Where an imported excess (LVR-ACC-10) counts as the person's own days beyond the
 * balance arithmetic: a leave-year switch must not strand a balance whose only data is an
 * excess, undoing a list must not archive a person who holds one, and both balance
 * resources state it.
 */

function importedExcessBalance(array $values = []): array
{
    $tenant = createTenant(['settings' => []]);
    $employee = Employee::factory()->create(['tenant_id' => $tenant->id]);
    $balance = LeaveBalance::query()->create([
        'tenant_id' => $tenant->id, 'employee_id' => $employee->id,
        'leave_type_id' => LeaveType::factory()->create(['tenant_id' => $tenant->id])->id,
        'year' => 2026, 'entitled_days' => 4, 'used_days' => 0, 'carried_days' => 0, 'pending_days' => 0,
        ...$values,
    ]);

    return [$tenant, $employee, $balance];
}

it('does not let the leave year change while a balance holds an imported excess', function () {
    [$tenant] = importedExcessBalance(['imported_excess_days' => 6]);
    app()->forgetScopedInstances();

    expect(LeaveYear::canChange($tenant->id))->toBeFalse();
});

it('lets the leave year change when the balance has only its entitlement', function () {
    [$tenant] = importedExcessBalance();
    app()->forgetScopedInstances();

    expect(LeaveYear::canChange($tenant->id))->toBeTrue();
});

it('reports an imported excess as leave use when a list is undone', function () {
    [$tenant, $employee] = importedExcessBalance(['imported_excess_days' => 6]);

    expect(app(AdditionUse::class)->reasons($tenant->id, [$employee->id]))
        ->toBe([$employee->id => [AdditionUse::LEAVE]]);
});

it('does not report a balance with only its entitlement as use', function () {
    [$tenant, $employee] = importedExcessBalance();

    expect(app(AdditionUse::class)->reasons($tenant->id, [$employee->id]))->toBe([]);
});

it('shows the imported excess, as a figure, in the balance resource', function () {
    [, , $balance] = importedExcessBalance(['imported_excess_days' => 6.0, 'carried_days' => 2.0]);

    $shown = (new LeaveBalanceResource($balance))->resolve();

    expect($shown['imported_excess_days'])->toBe(6.0)
        ->and($shown['entitled_days'])->toBe(4.0)
        ->and($shown['carried_days'])->toBe(2.0)
        ->and($shown['remaining_days'])->toBe(12.0);
});

it('adds the imported excess to the total a kiosk shows', function () {
    [, , $balance] = importedExcessBalance(['imported_excess_days' => 6.0, 'carried_days' => 2.0, 'used_days' => 1.0]);

    $shown = (new KioskLeaveBalanceResource($balance))->resolve();

    expect($shown['entitled_days'])->toBe(12.0)
        ->and($shown['remaining_days'])->toBe(11.0);
});
