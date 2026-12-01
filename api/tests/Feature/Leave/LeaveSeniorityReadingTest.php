<?php

declare(strict_types=1);

use App\Enums\AccrualType;
use App\Enums\UserRole;
use App\Models\Employee;
use App\Models\LeaveBalance;
use App\Models\LeaveType;
use App\Services\Leave\LeaveBalanceService;
use App\Services\Leave\LeaveYear;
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
        ->and($type->fresh()->seniority_first_step_history)->toBeNull()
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
        ->and($type->seniorityHistory())->toBe([['from_year' => 0, 'value' => 0], ['from_year' => 2027, 'value' => 1]]);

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
    expect($type->fresh()->seniorityHistory())->toBe([['from_year' => 0, 'value' => 0], ['from_year' => 2027, 'value' => 1]]);
    test()->putJson($base, ['seniority_first_step_after_years' => 0])->assertOk();

    $type = $type->fresh();
    expect($type->seniority_first_step_after_years)->toBe(0)
        ->and($type->seniority_first_step_history)->toBeNull()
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
    expect($type->seniorityHistory())->toBe([['from_year' => 0, 'value' => 1], ['from_year' => 2027, 'value' => 0]])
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

it('reads each leave year on the reading it was paid on after two moves: 0 in 2026, 1 in 2027 and 2028, 0 from 2029', function () {
    Carbon::setTestNow('2026-12-01 09:00:00');
    $tenant = createTenant(['settings' => ['leave_year' => 'gregorian']]);
    actingAsUser(['role' => UserRole::HR_ADMIN], $tenant);
    $type = readingType($tenant->id, 0);
    $url = "http://{$tenant->subdomain}.ethr.test/api/v1/leave-types/{$type->public_id}";

    // Moved to the law in 2026 (from 2027), and back to the generous reading in 2028 (from 2029).
    test()->putJson($url, ['seniority_first_step_after_years' => 1])->assertOk();
    Carbon::setTestNow('2028-03-01 09:00:00');
    test()->putJson($url, ['seniority_first_step_after_years' => 0])->assertOk();

    $type = $type->fresh();
    expect($type->seniorityHistory())->toBe([
        ['from_year' => 0, 'value' => 0], ['from_year' => 2027, 'value' => 1], ['from_year' => 2029, 'value' => 0],
    ])
        ->and($type->seniority_first_step_after_years)->toBe(0)
        ->and(array_map(fn (int $year): int => $type->seniorityFirstStepFor($year), [2025, 2026, 2027, 2028, 2029, 2030]))->toBe([0, 0, 1, 1, 0, 0]);
});

it('replaces a pending move made in the same year, and drops it when the move is undone', function () {
    $type = new LeaveType(['seniority_first_step_after_years' => 0]);

    $type->moveSeniorityFirstStep(1, 2026);
    $type->moveSeniorityFirstStep(0, 2026);
    expect($type->seniority_first_step_history)->toBeNull()
        ->and($type->seniority_first_step_after_years)->toBe(0);

    $type->moveSeniorityFirstStep(1, 2026);
    $type->moveSeniorityFirstStep(1, 2026);
    expect($type->seniorityHistory())->toBe([['from_year' => 0, 'value' => 0], ['from_year' => 2027, 'value' => 1]]);
});

it('gives a balance row made later for a past year the reading of that year', function () {
    Carbon::setTestNow('2028-03-01 09:00:00');
    $tenant = createTenant(['settings' => ['leave_year' => 'gregorian']]);
    $type = readingType($tenant->id, 0, [
        'accrual_type' => AccrualType::ANNUAL,
        'seniority_first_step_after_years' => 0,
        'seniority_first_step_history' => [['from_year' => 0, 'value' => 0], ['from_year' => 2027, 'value' => 1], ['from_year' => 2029, 'value' => 0]],
    ]);
    // Hired 2023-06-01: 3 completed years at the end of 2026, 4 at the end of 2027.
    $employee = Employee::factory()->create(['tenant_id' => $tenant->id, 'hire_date' => '2023-06-01']);

    $service = app(LeaveBalanceService::class);
    // 2026 was paid on reading 0 (3 years: 16 + 1 = 17); 2027 on reading 1 (4 years: 16 + intdiv(3, 2) = 17).
    // On reading 0 the 4 years of 2027 would be 18: the row made now must not read 18.
    expect((float) $service->getOrCreateBalance($employee, $type, 2026)->entitled_days)->toBe(17.0)
        ->and((float) $service->getOrCreateBalance($employee, $type, 2027)->entitled_days)->toBe(17.0);
});

it('collapses the history to the reading in force and re-enters a pending move when the leave year calendar changes', function (string $from, string $to) {
    Carbon::setTestNow('2026-12-01 09:00:00');
    $tenant = createTenant(['settings' => ['leave_year' => $from]]);
    actingAsUser(['role' => UserRole::TENANT_ADMIN], $tenant);
    $type = readingType($tenant->id, 0);
    $url = "http://{$tenant->subdomain}.ethr.test/api/v1/leave-types/{$type->public_id}";

    test()->putJson($url, ['seniority_first_step_after_years' => 1])->assertOk();
    $before = LeaveYear::of($from)->current();
    expect($type->fresh()->seniorityHistory())->toBe([['from_year' => 0, 'value' => 0], ['from_year' => $before + 1, 'value' => 1]]);

    test()->putJson("http://{$tenant->subdomain}.ethr.test/api/v1/settings", ['settings' => ['leave_year' => $to]])->assertOk();

    $after = LeaveYear::of($to)->current();
    $type = $type->fresh();
    // Still pending: it applies from the next year of the NEW calendar, not at once and not never.
    expect($type->seniorityHistory())->toBe([['from_year' => 0, 'value' => 0], ['from_year' => $after + 1, 'value' => 1]])
        ->and($type->seniorityFirstStepFor($after))->toBe(0)
        ->and($type->seniorityFirstStepFor($after + 1))->toBe(1);
})->with([
    'gregorian to ethiopian' => ['gregorian', 'ethiopian'],
    'ethiopian to gregorian' => ['ethiopian', 'gregorian'],
]);

it('collapses a history of settled moves to the reading in force when the calendar changes', function () {
    $type = new LeaveType(['seniority_first_step_after_years' => 0]);
    $type->seniority_first_step_history = [['from_year' => 0, 'value' => 0], ['from_year' => 2027, 'value' => 1], ['from_year' => 2029, 'value' => 0]];

    // Read in 2028 (reading 1 in force, a move back to 0 pending from 2029), the calendar changes to a year numbered 2020.
    $type->rebaseSeniorityHistory(2028, 2020);

    expect($type->seniorityHistory())->toBe([['from_year' => 0, 'value' => 1], ['from_year' => 2021, 'value' => 0]]);
});
