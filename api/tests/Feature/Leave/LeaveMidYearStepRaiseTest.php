<?php

declare(strict_types=1);

use App\Enums\AccrualType;
use App\Models\Employee;
use App\Models\LeaveBalance;
use App\Models\LeaveType;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

// LVR-ACC-08 (ruled 2026-12-01): the migration raises the CURRENT leave year's rows of annual-accrual
// types once, for a step reached during the year, and only where the row still holds the value the
// old rule wrote (the entitlement at the year's first day). Values are typed by hand.

afterEach(function () {
    Carbon::setTestNow();
});

function raiseMigration(): object
{
    return require database_path('migrations/2026_12_02_000002_raise_annual_accrual_balances_for_mid_year_steps.php');
}

function raiseType(object $tenant): LeaveType
{
    return LeaveType::factory()->create([
        'tenant_id' => $tenant->id, 'code' => 'sick_ls', 'accrual_type' => AccrualType::ANNUAL,
        'default_days' => 16, 'seniority_every_years' => 2, 'seniority_extra_days' => 1,
    ]);
}

function raiseFixture(object $tenant, LeaveType $type, string $hired, float $entitled, array $employee = []): array
{
    $person = Employee::factory()->create(['tenant_id' => $tenant->id, 'hire_date' => $hired, ...$employee]);
    $balance = LeaveBalance::query()->create([
        'tenant_id' => $tenant->id, 'employee_id' => $person->id, 'leave_type_id' => $type->id,
        'year' => 2026, 'entitled_days' => $entitled, 'used_days' => 0, 'carried_days' => 0, 'pending_days' => 0,
    ]);

    return [$person, $balance];
}

it('raises an untouched current-year row for a step reached during the year, and never lowers one', function () {
    Carbon::setTestNow('2026-12-01 09:00:00');
    $tenant = createTenant(['settings' => ['leave_year' => 'gregorian']]);

    $type = raiseType($tenant);
    // Hired 2024-03-15: 1 completed year on 2026-01-01 (the old rule: 16), 2 on 2026-12-31 (the new rule: 17).
    [, $untouched] = raiseFixture($tenant, $type, '2024-03-15', 16.0);
    // Same person kind, but HR wrote 20 by hand: not the old value, so left alone and counted for HR.
    [, $adjusted] = raiseFixture($tenant, $type, '2024-04-10', 20.0);
    // Hired 2022-01-01: 4 completed years on 2026-01-01 (the anniversary itself) and 4 on 2026-12-31: 18 both ways, no change.
    [, $steady] = raiseFixture($tenant, $type, '2022-01-01', 18.0);
    // Hired 2024-03-15 but already left on 2026-02-01: 1 year at the termination date, the new value is not above the old.
    [, $leaver] = raiseFixture($tenant, $type, '2024-03-15', 16.0, ['termination_date' => '2026-02-01']);

    $found = raiseMigration()->raise();

    expect((float) $untouched->fresh()->entitled_days)->toBe(17.0)
        ->and((float) $adjusted->fresh()->entitled_days)->toBe(20.0)
        ->and((float) $steady->fresh()->entitled_days)->toBe(18.0)
        ->and((float) $leaver->fresh()->entitled_days)->toBe(16.0)
        ->and($found[$tenant->id])->toBe(['raised' => 1, 'left_for_hr' => 1]);

    // Run twice: the raised row holds the new value, so nothing moves and only the hand-adjusted row is listed.
    $again = raiseMigration()->raise();
    expect((float) $untouched->fresh()->entitled_days)->toBe(17.0)
        ->and($again[$tenant->id])->toBe(['raised' => 0, 'left_for_hr' => 1]);
});

it('touches only the organisation it is counting for', function () {
    Carbon::setTestNow('2026-12-01 09:00:00');
    $mine = createTenant(['settings' => ['leave_year' => 'gregorian']]);
    $other = createTenant(['settings' => ['leave_year' => 'gregorian']]);
    [, $a] = raiseFixture($mine, raiseType($mine), '2024-03-15', 16.0);
    [, $b] = raiseFixture($other, raiseType($other), '2024-03-15', 16.0);

    $found = raiseMigration()->raise();

    expect((float) $a->fresh()->entitled_days)->toBe(17.0)
        ->and((float) $b->fresh()->entitled_days)->toBe(17.0)
        ->and($found[$mine->id]['raised'])->toBe(1)
        ->and($found[$other->id]['raised'])->toBe(1);
});

it('writes one log line per organisation with the counts, and no notification', function () {
    Carbon::setTestNow('2026-12-01 09:00:00');
    $tenant = createTenant(['settings' => ['leave_year' => 'gregorian']]);
    $type = raiseType($tenant);
    raiseFixture($tenant, $type, '2024-03-15', 16.0);
    raiseFixture($tenant, $type, '2024-04-10', 20.0);

    Log::spy();
    raiseMigration()->raise();

    Log::shouldHaveReceived('info')->withArgs(fn (string $message, array $context): bool => $message === 'leave.seniority.mid_year_step_raise'
        && $context['tenant_id'] === $tenant->id
        && $context['raised'] === 1
        && $context['left_for_hr_because_entitled_days_was_changed'] === 1)->once();
});

it('leaves a monthly-accrual type alone, even when its person has a step due and holds the old value', function () {
    Carbon::setTestNow('2026-12-01 09:00:00');
    $tenant = createTenant(['settings' => ['leave_year' => 'gregorian']]);
    $monthly = LeaveType::factory()->monthly()->create(['tenant_id' => $tenant->id, 'default_days' => 16, 'seniority_every_years' => 2, 'seniority_extra_days' => 1]);
    // Hired 2024-03-15 and at 16.0: exactly the row an annual type would raise to 17.0.
    $person = Employee::factory()->create(['tenant_id' => $tenant->id, 'hire_date' => '2024-03-15']);
    $row = LeaveBalance::query()->create([
        'tenant_id' => $tenant->id, 'employee_id' => $person->id, 'leave_type_id' => $monthly->id, 'year' => 2026,
        'entitled_days' => 16.0, 'used_days' => 0, 'carried_days' => 0, 'pending_days' => 0,
    ]);

    raiseMigration()->raise();

    expect((float) $row->fresh()->entitled_days)->toBe(16.0);
});

it('leaves a type with no step alone', function () {
    Carbon::setTestNow('2026-12-01 09:00:00');
    $tenant = createTenant(['settings' => ['leave_year' => 'gregorian']]);
    $flat = LeaveType::factory()->create(['tenant_id' => $tenant->id, 'code' => 'flat', 'accrual_type' => AccrualType::ANNUAL, 'default_days' => 16, 'seniority_every_years' => null, 'seniority_extra_days' => null]);
    $person = Employee::factory()->create(['tenant_id' => $tenant->id, 'hire_date' => '2024-03-15']);
    $row = LeaveBalance::query()->create([
        'tenant_id' => $tenant->id, 'employee_id' => $person->id, 'leave_type_id' => $flat->id, 'year' => 2026,
        'entitled_days' => 3.0, 'used_days' => 0, 'carried_days' => 0, 'pending_days' => 0,
    ]);

    raiseMigration()->raise();

    expect((float) $row->fresh()->entitled_days)->toBe(3.0);
});

it('does not read another organisation\'s employee for a balance that points at one', function () {
    Carbon::setTestNow('2026-12-01 09:00:00');
    $mine = createTenant(['settings' => ['leave_year' => 'gregorian']]);
    $other = createTenant(['settings' => ['leave_year' => 'gregorian']]);
    $type = raiseType($mine);
    // A balance of this organisation whose employee id is the other organisation's person, hired 2024-03-15:
    // read through that person it would be raised from 16.0 to 17.0.
    $stranger = Employee::factory()->create(['tenant_id' => $other->id, 'hire_date' => '2024-03-15']);
    $row = LeaveBalance::query()->create([
        'tenant_id' => $mine->id, 'employee_id' => $stranger->id, 'leave_type_id' => $type->id, 'year' => 2026,
        'entitled_days' => 16.0, 'used_days' => 0, 'carried_days' => 0, 'pending_days' => 0,
    ]);

    raiseMigration()->raise();

    expect((float) $row->fresh()->entitled_days)->toBe(16.0);
});

it('raises a large organisation in a few statements, not one per row', function () {
    Carbon::setTestNow('2026-12-01 09:00:00');
    $tenant = createTenant(['settings' => ['leave_year' => 'gregorian']]);
    $type = raiseType($tenant);
    $ids = [];
    foreach (range(1, 12) as $i) {
        [, $row] = raiseFixture($tenant, $type, '2024-03-15', 16.0);
        $ids[] = $row->id;
    }

    $queries = 0;
    DB::listen(function () use (&$queries): void {
        $queries++;
    });
    $found = raiseMigration()->raise();

    expect($found[$tenant->id]['raised'])->toBe(12)
        ->and(LeaveBalance::query()->whereIn('id', $ids)->where('entitled_days', 17.0)->count())->toBe(12)
        // tenants, leave types, one chunk read, one update, and the end of the chunk: not 12 updates.
        ->and($queries)->toBeLessThan(12);
});
