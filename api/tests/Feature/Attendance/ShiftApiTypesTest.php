<?php

declare(strict_types=1);

use App\Enums\UserRole;
use App\Models\Shift;
use App\Models\ShiftRotation;

/**
 * The generated API contract types the shift and rotation flags as boolean and
 * the minute and day counts as integer. These tests hold the JSON to that,
 * including when the request was form-encoded and every value arrived as text.
 * The expected types come from the generated contract, src/src/api/generated.ts: ShiftResource types
 * is_active, is_default and crosses_midnight as boolean and the three minute counts as number, and
 * ShiftRotationResource types is_active as boolean and cycle_days as number. The expected numbers are
 * the request's own.
 */
function shiftApiTypesUrl(object $tenant, string $path): string
{
    return "http://{$tenant->subdomain}.ethr.test/api/v1/{$path}";
}

it('returns the shift flags as booleans in the list', function () {
    $tenant = createTenant();
    actingAsUser(['role' => UserRole::HR_ADMIN], $tenant);
    Shift::factory()->create([
        'tenant_id' => $tenant->id,
        'is_default' => true,
        'is_active' => true,
        'grace_minutes' => 15,
        'early_departure_minutes' => 15,
        'break_minutes' => 60,
    ]);

    $row = test()->getJson(shiftApiTypesUrl($tenant, 'shifts'))->assertOk()->json('data.0');

    expect($row['is_active'])->toBeTrue()
        ->and($row['is_default'])->toBeTrue()
        ->and($row['crosses_midnight'])->toBeFalse()
        ->and($row['grace_minutes'])->toBe(15)
        ->and($row['early_departure_minutes'])->toBe(15)
        ->and($row['break_minutes'])->toBe(60);
});

it('returns integers and booleans for a shift created from a form', function () {
    $tenant = createTenant();
    actingAsUser(['role' => UserRole::HR_ADMIN], $tenant);

    $body = test()->withHeaders(['Accept' => 'application/json'])
        ->post(shiftApiTypesUrl($tenant, 'shifts'), [
            'name' => 'Form shift',
            'start_time' => '08:00',
            'end_time' => '17:00',
            'grace_minutes' => '20',
            'early_departure_minutes' => '10',
            'break_minutes' => '30',
            'working_days' => '1,2,3,4,5',
            'is_active' => '1',
            'is_default' => '1',
        ])
        ->assertCreated()
        ->json();

    expect($body['grace_minutes'])->toBe(20)
        ->and($body['early_departure_minutes'])->toBe(10)
        ->and($body['break_minutes'])->toBe(30)
        ->and($body['is_active'])->toBeTrue()
        ->and($body['is_default'])->toBeTrue()
        ->and($body['crosses_midnight'])->toBeFalse();
});

it('returns the rotation flag as a boolean and the cycle as an integer in the list', function () {
    $tenant = createTenant();
    actingAsUser(['role' => UserRole::HR_ADMIN], $tenant);
    ShiftRotation::factory()->create([
        'tenant_id' => $tenant->id,
        'cycle_days' => 7,
        'is_active' => true,
    ]);

    $row = test()->getJson(shiftApiTypesUrl($tenant, 'shift-rotations'))->assertOk()->json('data.0');

    expect($row['is_active'])->toBeTrue()
        ->and($row['cycle_days'])->toBe(7);
});

it('returns an integer cycle for a rotation created from a form', function () {
    $tenant = createTenant();
    actingAsUser(['role' => UserRole::HR_ADMIN], $tenant);
    $shift = Shift::factory()->create(['tenant_id' => $tenant->id]);

    $body = test()->withHeaders(['Accept' => 'application/json'])
        ->post(shiftApiTypesUrl($tenant, 'shift-rotations'), [
            'name' => 'Form rotation',
            'cycle_days' => '7',
            'is_active' => '1',
            'steps' => [['day_offset' => '0', 'shift_id' => $shift->public_id]],
        ])
        ->assertCreated()
        ->json();

    expect($body['cycle_days'])->toBe(7)
        ->and($body['is_active'])->toBeTrue();
});
