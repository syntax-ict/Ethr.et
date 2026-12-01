<?php

declare(strict_types=1);

use App\Enums\UserRole;
use App\Models\Employee;
use App\Models\LeaveBalance;
use App\Models\LeaveType;
use App\Services\Leave\LeaveBalanceService;
use App\Services\Onboarding\LeaveTypeCatalog;
use Carbon\Carbon;

// LVR-ENT-03 and LVR-ACC-07, LVR-ACC-08 (ruled 2026-12-01): the reading of Art. 77(1) is stored per
// leave type, and a step reached during a leave year counts for the whole of it. Every expected
// value below is typed by hand from the table of item 1 of docs/LEAVE-RULES.md.

afterEach(function () {
    Carbon::setTestNow();
});

function readingType(int $tenantId, int $reading, array $over = []): LeaveType
{
    return LeaveType::factory()->monthly()->create([
        'tenant_id' => $tenantId,
        'code' => 'annual',
        'default_days' => 16,
        'seniority_every_years' => 2,
        'seniority_extra_days' => 1,
        'seniority_first_step_after_years' => $reading,
        ...$over,
    ]);
}

function readingEntitlement(string $hired, LeaveType $type, string $asOf, int $tenantId): float
{
    $employee = Employee::factory()->create(['tenant_id' => $tenantId, 'hire_date' => $hired]);

    return app(LeaveBalanceService::class)->yearlyEntitlement($employee, $type, Carbon::parse($asOf));
}

it('leaves a type that exists at the reading it always had: 2, 3 and 4 completed years read 17, 17 and 18', function () {
    $tenant = createTenant();
    // A type made without naming a reading, as every type already in the database was: the column's default.
    $type = LeaveType::factory()->monthly()->create([
        'tenant_id' => $tenant->id, 'default_days' => 16, 'seniority_every_years' => 2, 'seniority_extra_days' => 1,
    ]);

    expect($type->fresh()->seniority_first_step_after_years)->toBe(0)
        ->and($type->fresh()->seniority_first_step_changes_from_year)->toBeNull()
        ->and(readingEntitlement('2024-06-01', $type, '2026-12-31', $tenant->id))->toBe(17.0)
        ->and(readingEntitlement('2023-06-01', $type, '2026-12-31', $tenant->id))->toBe(17.0)
        ->and(readingEntitlement('2022-06-01', $type, '2026-12-31', $tenant->id))->toBe(18.0);
});

it('reads the law at offset 1: 2, 3 and 4 completed years read 16, 17 and 17', function () {
    $tenant = createTenant();
    $type = readingType($tenant->id, 1);

    expect(readingEntitlement('2024-06-01', $type, '2026-12-31', $tenant->id))->toBe(16.0)
        ->and(readingEntitlement('2023-06-01', $type, '2026-12-31', $tenant->id))->toBe(17.0)
        ->and(readingEntitlement('2022-06-01', $type, '2026-12-31', $tenant->id))->toBe(17.0);
});

it('gives the default annual type of a new organisation the law\'s reading, and a type with no step none', function () {
    $annual = app(LeaveTypeCatalog::class)->resolve('annual');
    $sick = app(LeaveTypeCatalog::class)->resolve('sick');

    expect($annual['seniority_first_step_after_years'])->toBe(1)
        ->and($annual['seniority_every_years'])->toBe(2)
        ->and($sick['seniority_first_step_after_years'])->toBe(0)
        ->and($sick['seniority_every_years'])->toBeNull();
});

it('applies a move to the law\'s reading from the next leave year, so nobody\'s figure falls', function () {
    Carbon::setTestNow('2026-12-01 09:00:00');
    $tenant = createTenant(['settings' => ['leave_year' => 'gregorian']]);
    actingAsUser(['role' => UserRole::HR_ADMIN], $tenant);
    $type = readingType($tenant->id, 0);
    $base = "http://{$tenant->subdomain}.ethr.test/api/v1/leave-types/{$type->public_id}";

    test()->putJson($base, ['seniority_first_step_after_years' => 1])
        ->assertOk()
        ->assertJsonPath('seniority_first_step_after_years', 1);

    $type = $type->fresh();
    expect($type->seniority_first_step_after_years)->toBe(1)
        ->and($type->seniority_first_step_changes_from_year)->toBe(2027);

    // Hired 2024-06-01: 2 completed years at the end of 2026, 3 at the end of 2027.
    // 2026 stays on A (17); 2027 is B at 3 years: 16 + intdiv(2, 2) = 17. Not lower.
    // Hired 2022-06-01: 4 years at the end of 2026 (A: 18), 5 at the end of 2027 (B: 18).
    // Hired 2025-06-01: 1 year (16 under both), then 2 years: B 16.
    $cases = [
        ['2024-06-01', '2026-12-31', 17.0], ['2024-06-01', '2027-12-31', 17.0],
        ['2022-06-01', '2026-12-31', 18.0], ['2022-06-01', '2027-12-31', 18.0],
        ['2025-06-01', '2026-12-31', 16.0], ['2025-06-01', '2027-12-31', 16.0],
        // A year before the move reads as it always did: 2025, hired 2022-06-01, 3 years: 17 under both.
        ['2022-06-01', '2025-12-31', 17.0],
        // The case the delay protects: hired 2024-06-01, 2026 has 2 years. Read on B from 2027 on, 2026 would be 16 against 17.
    ];
    foreach ($cases as [$hired, $asOf, $want]) {
        expect(readingEntitlement($hired, $type, $asOf, $tenant->id))->toBe($want, "hired {$hired}, taken {$asOf}");
    }
});

it('cancels a move back before it has taken effect', function () {
    Carbon::setTestNow('2026-12-01 09:00:00');
    $tenant = createTenant(['settings' => ['leave_year' => 'gregorian']]);
    actingAsUser(['role' => UserRole::HR_ADMIN], $tenant);
    $type = readingType($tenant->id, 0);
    $base = "http://{$tenant->subdomain}.ethr.test/api/v1/leave-types/{$type->public_id}";

    test()->putJson($base, ['seniority_first_step_after_years' => 1])->assertOk();
    // The move is pending until 2027: the stored reading is 1, and 2026 still reads 0.
    expect($type->fresh()->seniority_first_step_changes_from_year)->toBe(2027);
    test()->putJson($base, ['seniority_first_step_after_years' => 0])->assertOk();

    $type = $type->fresh();
    expect($type->seniority_first_step_after_years)->toBe(0)
        ->and($type->seniority_first_step_changes_from_year)->toBeNull()
        // 2026 is still A: hired 2024-06-01, 2 years, 17.
        ->and(readingEntitlement('2024-06-01', $type, '2026-12-31', $tenant->id))->toBe(17.0);
});

it('moves from the law\'s reading to the more generous one from the next leave year too', function () {
    Carbon::setTestNow('2026-12-01 09:00:00');
    $tenant = createTenant(['settings' => ['leave_year' => 'gregorian']]);
    actingAsUser(['role' => UserRole::HR_ADMIN], $tenant);
    $type = readingType($tenant->id, 1);
    $base = "http://{$tenant->subdomain}.ethr.test/api/v1/leave-types/{$type->public_id}";

    test()->putJson($base, ['seniority_first_step_after_years' => 0])->assertOk();

    $type = $type->fresh();
    expect($type->seniority_first_step_changes_from_year)->toBe(2027)
        // 2026 stays on B (hired 2024-06-01, 2 years: 16), 2027 is on A (3 years: 17).
        ->and(readingEntitlement('2024-06-01', $type, '2026-12-31', $tenant->id))->toBe(16.0)
        ->and(readingEntitlement('2024-06-01', $type, '2027-12-31', $tenant->id))->toBe(17.0);
});

it('refuses a reading that is neither 0 nor 1', function () {
    $tenant = createTenant();
    actingAsUser(['role' => UserRole::HR_ADMIN], $tenant);
    $type = readingType($tenant->id, 0);

    test()->putJson("http://{$tenant->subdomain}.ethr.test/api/v1/leave-types/{$type->public_id}", ['seniority_first_step_after_years' => 2])
        ->assertStatus(422)
        ->assertJsonValidationErrors('seniority_first_step_after_years');
});

it('carries the reading on the leave type resource, and a type made without one reads 0', function () {
    $tenant = createTenant();
    actingAsUser(['role' => UserRole::HR_ADMIN], $tenant);
    $base = "http://{$tenant->subdomain}.ethr.test/api/v1/leave-types";

    test()->postJson($base, ['name' => 'Long service', 'code' => 'annual_ls', 'default_days' => 20, 'accrual_type' => 'monthly'])
        ->assertCreated()
        ->assertJsonPath('seniority_first_step_after_years', 0);
    test()->postJson($base, ['name' => 'Long service law', 'code' => 'annual_law', 'default_days' => 16, 'accrual_type' => 'monthly', 'seniority_every_years' => 2, 'seniority_extra_days' => 1, 'seniority_first_step_after_years' => 1])
        ->assertCreated()
        ->assertJsonPath('seniority_first_step_after_years', 1);
});

// LVR-ACC-07: a leaver earns no step after leaving.
it('counts service to the termination date when the monthly target is taken after leaving', function () {
    $tenant = createTenant(['settings' => ['leave_year' => 'gregorian']]);
    $type = readingType($tenant->id, 1);
    $employee = Employee::factory()->create([
        'tenant_id' => $tenant->id, 'gender' => 'male', 'hire_date' => '2023-09-15', 'termination_date' => '2026-06-30',
    ]);

    Carbon::setTestNow('2026-06-15');
    app(LeaveBalanceService::class)->accrueMonthly($tenant->id);
    $june = (float) LeaveBalance::where('employee_id', $employee->id)->where('leave_type_id', $type->id)->value('entitled_days');

    Carbon::setTestNow('2026-09-15');
    app(LeaveBalanceService::class)->accrueMonthly($tenant->id);
    $september = (float) LeaveBalance::where('employee_id', $employee->id)->where('leave_type_id', $type->id)->value('entitled_days');

    // 16 x 6 / 12 = 8.0 both times. Counted to 2026-09-30 the September run would give 17 x 6 / 12 = 8.5.
    expect($june)->toBe(8.0)->and($september)->toBe(8.0);
});
