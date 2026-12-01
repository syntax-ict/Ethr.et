<?php

declare(strict_types=1);

use App\Enums\UserRole;
use App\Models\AttendanceRecord;
use App\Models\Employee;
use App\Models\Shift;
use App\Models\Tenant;

/**
 * The two-segment shift over the API: validation of the pair, the edit guard,
 * what a new shift does not inherit, and the shape of the resource
 * (docs/audit/SPLIT-SHIFT-PLAN-2026-11-30.md, Revision 3).
 */
function segUrl(Tenant $tenant, string $path = ''): string
{
    return "http://{$tenant->subdomain}.ethr.test/api/v1/shifts{$path}";
}

/** @return array{0: Tenant, 1: Shift} A saved 08:00-18:00 shift with 12:00 and 14:00 as its segments. */
function segSavedShift(array $attributes = []): array
{
    $tenant = createTenant();
    actingAsUser(['role' => UserRole::HR_ADMIN], $tenant);

    $shift = Shift::factory()->create($attributes + [
        'tenant_id' => $tenant->id,
        'start_time' => '08:00',
        'end_time' => '18:00',
        'split_out_time' => '12:00',
        'split_in_time' => '14:00',
        'break_minutes' => 0,
    ]);

    return [$tenant, $shift];
}

function segBody(array $override = []): array
{
    return $override + [
        'name' => 'Split day',
        'start_time' => '08:00',
        'end_time' => '18:00',
        'split_out_time' => '12:00',
        'split_in_time' => '14:00',
    ];
}

function segRecord(Tenant $tenant, Shift $shift): void
{
    $employee = Employee::factory()->create(['tenant_id' => $tenant->id]);
    AttendanceRecord::factory()->create([
        'tenant_id' => $tenant->id,
        'employee_id' => $employee->id,
        'shift_id' => $shift->id,
        'date' => '2026-11-02',
    ]);
}

// ── Creating ──

test('a split shift is created and both times are echoed as HH:MM', function () {
    $tenant = createTenant();
    actingAsUser(['role' => UserRole::HR_ADMIN], $tenant);

    test()->postJson(segUrl($tenant), segBody())
        ->assertStatus(201)
        ->assertJsonPath('split_out_time', '12:00')
        ->assertJsonPath('split_in_time', '14:00')
        ->assertJsonMissingPath('id');

    $this->assertDatabaseHas('shifts', ['name' => 'Split day', 'tenant_id' => $tenant->id]);
});

test('a plain shift answers null for both split times', function () {
    $tenant = createTenant();
    actingAsUser(['role' => UserRole::HR_ADMIN], $tenant);

    test()->postJson(segUrl($tenant), ['name' => 'Plain', 'start_time' => '08:00', 'end_time' => '17:00'])
        ->assertStatus(201)
        ->assertJsonPath('split_out_time', null)
        ->assertJsonPath('split_in_time', null);
});

test('the resource gives HH:MM even when the database returns seconds', function () {
    [$tenant, $shift] = segSavedShift();
    Shift::query()->whereKey($shift->id)->update(['split_out_time' => '12:00:00', 'split_in_time' => '14:00:00']);

    test()->getJson(segUrl($tenant, '/'.$shift->public_id))
        ->assertOk()
        ->assertJsonPath('split_out_time', '12:00')
        ->assertJsonPath('split_in_time', '14:00')
        ->assertJsonMissingPath('id');
});

test('a new shift does not inherit the segments of the default shift', function () {
    $tenant = createTenant();
    actingAsUser(['role' => UserRole::HR_ADMIN], $tenant);
    Shift::factory()->default()->create([
        'tenant_id' => $tenant->id,
        'start_time' => '08:00',
        'end_time' => '18:00',
        'split_out_time' => '12:00',
        'split_in_time' => '14:00',
    ]);

    test()->postJson(segUrl($tenant), ['name' => 'Plain', 'start_time' => '08:00', 'end_time' => '17:00'])
        ->assertStatus(201)
        ->assertJsonPath('split_out_time', null)
        ->assertJsonPath('split_in_time', null);
});

// ── Validation: the pair, on create ──

test('both split times or neither', function (array $override, string $field) {
    $tenant = createTenant();
    actingAsUser(['role' => UserRole::HR_ADMIN], $tenant);

    test()->postJson(segUrl($tenant), segBody($override))
        ->assertStatus(422)
        ->assertJsonValidationErrors($field);
})->with([
    'out without in' => [['split_in_time' => null], 'split_in_time'],
    'in without out' => [['split_out_time' => null], 'split_out_time'],
]);

test('the split times must lie inside the shift in order', function (array $override, string $field) {
    $tenant = createTenant();
    actingAsUser(['role' => UserRole::HR_ADMIN], $tenant);

    test()->postJson(segUrl($tenant), segBody($override))
        ->assertStatus(422)
        ->assertJsonValidationErrors($field);
})->with([
    'out before the start' => [['split_out_time' => '07:00'], 'split_out_time'],
    'out at the start' => [['split_out_time' => '08:00'], 'split_out_time'],
    'out at the end' => [['split_out_time' => '18:00', 'split_in_time' => '18:30'], 'split_out_time'],
    'in before out' => [['split_in_time' => '11:00'], 'split_in_time'],
    'in equal to out' => [['split_in_time' => '12:00'], 'split_in_time'],
    'in at the end' => [['split_in_time' => '18:00'], 'split_in_time'],
    'in after the end' => [['split_in_time' => '19:00'], 'split_in_time'],
]);

test('each segment is at least thirty minutes', function (array $override, string $field) {
    $tenant = createTenant();
    actingAsUser(['role' => UserRole::HR_ADMIN], $tenant);

    test()->postJson(segUrl($tenant), segBody($override))
        ->assertStatus(422)
        ->assertJsonValidationErrors($field);
})->with([
    'first segment 29 minutes' => [['split_out_time' => '08:29'], 'split_out_time'],
    'second segment 29 minutes' => [['split_in_time' => '17:31'], 'split_in_time'],
]);

test('segments of exactly thirty minutes are accepted', function () {
    $tenant = createTenant();
    actingAsUser(['role' => UserRole::HR_ADMIN], $tenant);

    test()->postJson(segUrl($tenant), segBody(['split_out_time' => '08:30', 'split_in_time' => '17:30']))
        ->assertStatus(201);
});

test('a night shift compares along its own clock', function () {
    $tenant = createTenant();
    actingAsUser(['role' => UserRole::HR_ADMIN], $tenant);

    $night = ['start_time' => '22:00', 'end_time' => '06:00'];

    test()->postJson(segUrl($tenant), segBody($night + ['split_out_time' => '23:30', 'split_in_time' => '01:00']))
        ->assertStatus(201);
    test()->postJson(segUrl($tenant), segBody($night + ['name' => 'Night B', 'split_out_time' => '02:00', 'split_in_time' => '03:00']))
        ->assertStatus(201);
    // In before out once the clock is unrolled from 22:00.
    test()->postJson(segUrl($tenant), segBody($night + ['name' => 'Night C', 'split_out_time' => '01:00', 'split_in_time' => '23:30']))
        ->assertStatus(422)
        ->assertJsonValidationErrors('split_in_time');
    // Out after the shift's own end (07:00 is past 06:00).
    test()->postJson(segUrl($tenant), segBody($night + ['name' => 'Night D', 'split_out_time' => '07:00', 'split_in_time' => '07:30']))
        ->assertStatus(422)
        ->assertJsonValidationErrors('split_out_time');
});

test('break_minutes keeps its own rule beside a split', function () {
    $tenant = createTenant();
    actingAsUser(['role' => UserRole::HR_ADMIN], $tenant);

    test()->postJson(segUrl($tenant), segBody(['break_minutes' => 181]))
        ->assertStatus(422)
        ->assertJsonValidationErrors('break_minutes');
    test()->postJson(segUrl($tenant), segBody(['break_minutes' => 15]))
        ->assertStatus(201)
        ->assertJsonPath('break_minutes', 15);
});

test('a split time with the wrong format is refused', function () {
    $tenant = createTenant();
    actingAsUser(['role' => UserRole::HR_ADMIN], $tenant);

    test()->postJson(segUrl($tenant), segBody(['split_out_time' => 'noon']))
        ->assertStatus(422)
        ->assertJsonValidationErrors('split_out_time');
});

test('the messages exist in english, amharic and afaan oromoo in house style', function (string $locale) {
    foreach (['split_requires_both', 'split_out_outside', 'split_in_outside', 'split_segment_short', 'split_locked', 'split_bounds_locked'] as $key) {
        $text = __("shift.{$key}", ['minutes' => 30], $locale);

        expect($text)->not->toBe("shift.{$key}")
            ->and($text)->not->toContain('—')
            ->and($text)->not->toContain('!');
    }
})->with(['en', 'am', 'om']);

// ── Validation: a patch is judged against the saved shift ──

test('a patch sending only end_time cannot leave a saved segment outside the shift', function () {
    [$tenant, $shift] = segSavedShift();

    test()->putJson(segUrl($tenant, '/'.$shift->public_id), ['end_time' => '13:00'])
        ->assertStatus(422)
        ->assertJsonValidationErrors('split_in_time');
});

test('a patch sending only start_time is judged against the saved segments', function () {
    [$tenant, $shift] = segSavedShift();

    test()->putJson(segUrl($tenant, '/'.$shift->public_id), ['start_time' => '11:45'])
        ->assertStatus(422)
        ->assertJsonValidationErrors('split_out_time');
});

test('a patch sending one split time to a plain shift leaves the pair incomplete', function (array $patch, string $field) {
    [$tenant, $shift] = segSavedShift(['split_out_time' => null, 'split_in_time' => null]);

    test()->putJson(segUrl($tenant, '/'.$shift->public_id), $patch)
        ->assertStatus(422)
        ->assertJsonValidationErrors($field);
})->with([
    'out alone' => [['split_out_time' => '12:00'], 'split_in_time'],
    'in alone' => [['split_in_time' => '14:00'], 'split_out_time'],
]);

test('a patch sending only split_in_time before the saved split_out_time is refused', function () {
    [$tenant, $shift] = segSavedShift();

    test()->putJson(segUrl($tenant, '/'.$shift->public_id), ['split_in_time' => '11:00'])
        ->assertStatus(422)
        ->assertJsonValidationErrors('split_in_time');
});

test('a patch sending only split_out_time past the saved split_in_time is refused', function () {
    [$tenant, $shift] = segSavedShift();

    test()->putJson(segUrl($tenant, '/'.$shift->public_id), ['split_out_time' => '15:00'])
        ->assertStatus(422)
        ->assertJsonValidationErrors('split_in_time');
});

test('a patch of one field is accepted when the merged result holds', function () {
    [$tenant, $shift] = segSavedShift();

    test()->putJson(segUrl($tenant, '/'.$shift->public_id), ['end_time' => '19:00'])
        ->assertOk()
        ->assertJsonPath('end_time', '19:00')
        ->assertJsonPath('split_out_time', '12:00');
    test()->putJson(segUrl($tenant, '/'.$shift->public_id), ['split_in_time' => '13:30'])
        ->assertOk()
        ->assertJsonPath('split_in_time', '13:30');
});

test('both split times can be cleared together on a shift with no attendance', function () {
    [$tenant, $shift] = segSavedShift();

    test()->putJson(segUrl($tenant, '/'.$shift->public_id), ['split_out_time' => null, 'split_in_time' => null])
        ->assertOk()
        ->assertJsonPath('split_out_time', null)
        ->assertJsonPath('split_in_time', null);

    expect($shift->fresh()->isSplit())->toBeFalse();
});

test('clearing one split time alone is refused', function () {
    [$tenant, $shift] = segSavedShift();

    test()->putJson(segUrl($tenant, '/'.$shift->public_id), ['split_in_time' => null])
        ->assertStatus(422)
        ->assertJsonValidationErrors('split_in_time');
});

// ── The edit guard ──

test('setting a second segment on a shift with attendance is refused', function () {
    [$tenant, $shift] = segSavedShift(['split_out_time' => null, 'split_in_time' => null]);
    segRecord($tenant, $shift);

    test()->putJson(segUrl($tenant, '/'.$shift->public_id), ['split_out_time' => '12:00', 'split_in_time' => '14:00'])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['split_out_time', 'split_in_time'])
        ->assertJsonPath('errors.split_out_time.0', __('shift.split_locked'));
    expect($shift->fresh()->isSplit())->toBeFalse();
});

test('changing a second segment on a shift with attendance is refused', function () {
    [$tenant, $shift] = segSavedShift();
    segRecord($tenant, $shift);

    test()->putJson(segUrl($tenant, '/'.$shift->public_id), ['split_in_time' => '13:00'])
        ->assertStatus(422)
        ->assertJsonValidationErrors('split_in_time');
    expect(substr((string) $shift->fresh()->split_in_time, 0, 5))->toBe('14:00');
});

test('clearing a second segment on a shift with attendance is refused', function () {
    [$tenant, $shift] = segSavedShift();
    segRecord($tenant, $shift);

    test()->putJson(segUrl($tenant, '/'.$shift->public_id), ['split_out_time' => null, 'split_in_time' => null])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['split_out_time', 'split_in_time']);
    expect($shift->fresh()->isSplit())->toBeTrue();
});

test('resending the same segment, or editing other fields, is allowed with attendance', function () {
    [$tenant, $shift] = segSavedShift();
    segRecord($tenant, $shift);

    test()->putJson(segUrl($tenant, '/'.$shift->public_id), ['split_out_time' => '12:00', 'split_in_time' => '14:00', 'name' => 'Renamed'])
        ->assertOk()
        ->assertJsonPath('name', 'Renamed');
});

test('attendance of another organisation does not lock this shift', function () {
    [$tenant, $shift] = segSavedShift();
    $other = createTenant();
    $employee = Employee::factory()->create(['tenant_id' => $other->id]);
    $otherShift = Shift::factory()->create(['tenant_id' => $other->id]);
    AttendanceRecord::factory()->create([
        'tenant_id' => $other->id,
        'employee_id' => $employee->id,
        'shift_id' => $otherShift->id,
        'date' => '2026-11-02',
    ]);
    actingAsUser(['role' => UserRole::HR_ADMIN], $tenant);

    test()->putJson(segUrl($tenant, '/'.$shift->public_id), ['split_in_time' => '13:00'])
        ->assertOk();
});

test('moving the start or end of a split shift with attendance is refused', function (string $field, string $value) {
    [$tenant, $shift] = segSavedShift();
    segRecord($tenant, $shift);
    $saved = substr((string) $shift->{$field}, 0, 5);

    test()->putJson(segUrl($tenant, '/'.$shift->public_id), [$field => $value])
        ->assertStatus(422)
        ->assertJsonValidationErrors($field)
        ->assertJsonPath("errors.{$field}.0", __('shift.split_bounds_locked'));
    expect(substr((string) $shift->fresh()->{$field}, 0, 5))->toBe($saved);
})->with([
    'start' => ['start_time', '07:30'],
    'end' => ['end_time', '19:00'],
]);

test('moving the start of a plain shift with attendance is still allowed', function () {
    [$tenant, $shift] = segSavedShift(['split_out_time' => null, 'split_in_time' => null]);
    segRecord($tenant, $shift);

    test()->putJson(segUrl($tenant, '/'.$shift->public_id), ['start_time' => '07:30'])
        ->assertOk()
        ->assertJsonPath('start_time', '07:30');
});

test('resending the same start and end of a split shift with attendance is allowed', function () {
    [$tenant, $shift] = segSavedShift();
    segRecord($tenant, $shift);

    test()->putJson(segUrl($tenant, '/'.$shift->public_id), [
        'start_time' => substr((string) $shift->start_time, 0, 5),
        'end_time' => substr((string) $shift->end_time, 0, 5),
    ])->assertOk();
});
