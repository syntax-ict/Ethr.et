<?php

declare(strict_types=1);

use App\Enums\UserRole;
use App\Models\LeaveType;
use App\Services\Leave\SeniorityFloor;

// LVR-ENT-06 (ruled 2026-12-01): the type's own formula, with its reading, is never below the law
// 16 + intdiv(y - 1, 2) for any y from 1 to 45 completed years. The law, by hand:
//   y  1  2  3  4  5  6  7  8  9 10 11 12 ...
//      16 16 17 17 18 18 19 19 20 20 21 21 ...

it('finds the first completed year a type falls below the law, running every year from 1 to 45', function (float $days, ?int $every, ?float $extra, int $reading, ?array $want) {
    expect(SeniorityFloor::firstShortfall($days, $every, $extra, $reading))->toBe($want);
})->with([
    // Field by field this looks fine (16 is not below 16, every 4 is above every 2 ...) and is not:
    // 16 + intdiv(y, 4) x 2 gives 16 at 3 completed years, the law 17. Above the law at 4 (18 against 17).
    'default 16, every 4, extra 2' => [16.0, 4, 2.0, 0, ['year' => 3, 'days' => 16.0, 'law' => 17.0, 'short' => 1.0]],
    // Default 20 with the step cleared is above the law for ten years and 1 below it from 11: 20 against 21.
    'default 20, step cleared' => [20.0, null, null, 0, ['year' => 11, 'days' => 20.0, 'law' => 21.0, 'short' => 1.0]],
    'default 20, step zero' => [20.0, 0, 0.0, 0, ['year' => 11, 'days' => 20.0, 'law' => 21.0, 'short' => 1.0]],
    // The law's own figure, both readings: 16 + intdiv(y, 2) - at offset 0 it is above the law, at 1 it equals it.
    'the law, offset 1' => [16.0, 2, 1.0, 1, null],
    'more than the law, offset 0' => [16.0, 2, 1.0, 0, null],
    // Every 3, extra 1, offset 0: 16, 16, 17, 17, 17 against 16, 16, 17, 17, 18: short by 1 at 5.
    'default 16, every 3, extra 1' => [16.0, 3, 1.0, 0, ['year' => 5, 'days' => 17.0, 'law' => 18.0, 'short' => 1.0]],
    // Every year one more day beats the law from the start.
    'default 16, every 1, extra 1, offset 1' => [16.0, 1, 1.0, 1, null],
    // No step at 16 is below the law from 3 years: 16 against 17.
    'default 16, no step' => [16.0, null, null, 0, ['year' => 3, 'days' => 16.0, 'law' => 17.0, 'short' => 1.0]],
    'default 19, no step' => [19.0, null, null, 0, ['year' => 9, 'days' => 19.0, 'law' => 20.0, 'short' => 1.0]],
]);

function floorTypeUrl(object $tenant, ?LeaveType $type = null): string
{
    $base = "http://{$tenant->subdomain}.ethr.test/api/v1/leave-types";

    return $type === null ? $base : "{$base}/{$type->public_id}";
}

it('refuses to save an annual type that falls below the law, and says which year and by how much', function (array $fields, string $year, string $short) {
    $tenant = createTenant();
    actingAsUser(['role' => UserRole::HR_ADMIN], $tenant);

    $response = test()->postJson(floorTypeUrl($tenant), [
        'name' => 'Annual', 'code' => 'annual', 'accrual_type' => 'monthly', ...$fields,
    ])->assertStatus(422);

    $message = $response->json('errors.seniority_extra_days.0') ?? $response->json('errors.default_days.0') ?? '';
    expect($message)->toContain($year)->toContain($short);
})->with([
    'every 4 extra 2' => [['default_days' => 16, 'seniority_every_years' => 4, 'seniority_extra_days' => 2], '3 completed years', '1'],
    'step cleared at 20' => [['default_days' => 20], '11 completed years', '1'],
]);

it('accepts an annual type at the law\'s reading or above it', function (array $fields) {
    $tenant = createTenant();
    actingAsUser(['role' => UserRole::HR_ADMIN], $tenant);

    test()->postJson(floorTypeUrl($tenant), [
        'name' => 'Annual', 'code' => 'annual', 'accrual_type' => 'monthly', ...$fields,
    ])->assertCreated();
})->with([
    'the law' => [['default_days' => 16, 'seniority_every_years' => 2, 'seniority_extra_days' => 1, 'seniority_first_step_after_years' => 1]],
    'more than the law' => [['default_days' => 16, 'seniority_every_years' => 2, 'seniority_extra_days' => 1, 'seniority_first_step_after_years' => 0]],
    'one a year' => [['default_days' => 16, 'seniority_every_years' => 1, 'seniority_extra_days' => 1]],
]);

it('does not hold a type with another code to the seniority floor', function () {
    $tenant = createTenant();
    actingAsUser(['role' => UserRole::HR_ADMIN], $tenant);

    test()->postJson(floorTypeUrl($tenant), [
        'name' => 'Long service', 'code' => 'annual_ls', 'accrual_type' => 'monthly', 'default_days' => 16,
    ])->assertCreated();
});

it('saves a rename of an existing annual type that is below the floor, and refuses a change of its days to another figure below it', function () {
    $tenant = createTenant();
    actingAsUser(['role' => UserRole::HR_ADMIN], $tenant);
    $type = LeaveType::factory()->monthly()->create(['tenant_id' => $tenant->id, 'code' => 'annual', 'default_days' => 16, 'seniority_every_years' => null, 'seniority_extra_days' => null]);

    // The gap was already there: a rename, a switch or the same figures sent back are saved.
    test()->putJson(floorTypeUrl($tenant, $type), ['name' => 'Annual leave'])->assertOk();
    test()->putJson(floorTypeUrl($tenant, $type), ['name' => 'Annual leave', 'default_days' => 16, 'seniority_every_years' => null, 'seniority_extra_days' => null, 'seniority_first_step_after_years' => 0, 'is_active' => false])->assertOk();

    // A change of the days to another figure that is still below the law is refused: 18 is below 19 at 7 years.
    test()->putJson(floorTypeUrl($tenant, $type), ['default_days' => 18])
        ->assertStatus(422)
        ->assertJsonValidationErrors('seniority_extra_days');

    // Giving it the law's step fixes it.
    test()->putJson(floorTypeUrl($tenant, $type), ['seniority_every_years' => 2, 'seniority_extra_days' => 1, 'seniority_first_step_after_years' => 1])
        ->assertOk();
});

it('shows the first year a type falls below the law on the type, and nothing on a compliant one', function (array $fields, ?int $year) {
    $tenant = createTenant();
    actingAsUser(['role' => UserRole::HR_ADMIN], $tenant);
    $type = LeaveType::factory()->monthly()->create(['tenant_id' => $tenant->id, 'code' => 'annual', ...$fields]);

    $response = test()->getJson(floorTypeUrl($tenant, $type))
        ->assertOk()
        ->assertJsonPath('below_statutory_floor_from_year', $year);
    // null must be sent, not left out.
    expect($response->json())->toHaveKey('below_statutory_floor_from_year');
})->with([
    'every 4 extra 2 (below at 3 years)' => [['default_days' => 16, 'seniority_every_years' => 4, 'seniority_extra_days' => 2, 'seniority_first_step_after_years' => 0], 3],
    '20 with the step cleared (below at 11 years)' => [['default_days' => 20, 'seniority_every_years' => null, 'seniority_extra_days' => null], 11],
    'the law, offset 1' => [['default_days' => 16, 'seniority_every_years' => 2, 'seniority_extra_days' => 1, 'seniority_first_step_after_years' => 1], null],
    'more than the law, offset 0' => [['default_days' => 16, 'seniority_every_years' => 2, 'seniority_extra_days' => 1, 'seniority_first_step_after_years' => 0], null],
]);

it('shows no gap on a type whose code is not annual', function () {
    $tenant = createTenant();
    actingAsUser(['role' => UserRole::HR_ADMIN], $tenant);
    $type = LeaveType::factory()->monthly()->create(['tenant_id' => $tenant->id, 'code' => 'annual_ls', 'default_days' => 16, 'seniority_every_years' => null, 'seniority_extra_days' => null]);

    expect(test()->getJson(floorTypeUrl($tenant, $type))->assertOk()->json())->toHaveKey('below_statutory_floor_from_year', null);
});

it('checks a request that only changes the code to annual', function () {
    $tenant = createTenant();
    actingAsUser(['role' => UserRole::HR_ADMIN], $tenant);
    $type = LeaveType::factory()->monthly()->create(['tenant_id' => $tenant->id, 'code' => 'annual_ls', 'default_days' => 16, 'seniority_every_years' => null, 'seniority_extra_days' => null]);

    // 16 days with no step is below the law from 3 completed years: becoming `annual` brings it under the floor.
    test()->putJson(floorTypeUrl($tenant, $type), ['code' => 'annual'])
        ->assertStatus(422)
        ->assertJsonValidationErrors('seniority_extra_days');
    expect($type->fresh()->code)->toBe('annual_ls');
});
