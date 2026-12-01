<?php

declare(strict_types=1);

use App\Enums\UserRole;
use App\Models\AttendanceRecord;
use App\Models\AttendanceSetting;
use App\Models\Employee;
use App\Services\Attendance\AbsenceWindow;
use App\Services\Dashboard\DashboardCacheVersion;

// ── Show Settings ──

test('hr admin can view attendance settings', function () {
    $tenant = createTenant();
    actingAsUser(['role' => UserRole::HR_ADMIN], $tenant);

    $response = test()->getJson("http://{$tenant->subdomain}.ethr.test/api/v1/attendance/settings");

    $response->assertOk()
        ->assertJsonPath('geofence_required', false)
        ->assertJsonPath('kiosk_pin_required', false)
        ->assertJsonPath('qr_expiry_minutes', 30)
        ->assertJsonMissingPath('grace_period_minutes')
        ->assertJsonPath('ot_daily_cap_minutes', 120)
        ->assertJsonPath('confidence_threshold', 70);

    // Should auto-create with defaults
    expect(AttendanceSetting::count())->toBe(1);
});

test('employee cannot view attendance settings', function () {
    $tenant = createTenant();
    $employee = Employee::factory()->create(['tenant_id' => $tenant->id]);
    $user = createUser(['role' => UserRole::EMPLOYEE, 'employee_id' => $employee->id], $tenant);
    test()->actingAs($user);

    test()->getJson("http://{$tenant->subdomain}.ethr.test/api/v1/attendance/settings")
        ->assertForbidden();
});

// ── Update Settings ──

test('hr admin can update attendance settings', function () {
    $tenant = createTenant();
    actingAsUser(['role' => UserRole::HR_ADMIN], $tenant);

    // First fetch to auto-create
    test()->getJson("http://{$tenant->subdomain}.ethr.test/api/v1/attendance/settings");

    test()->putJson("http://{$tenant->subdomain}.ethr.test/api/v1/attendance/settings", [
        'geofence_required' => true,
        'kiosk_pin_required' => true,
        'qr_expiry_minutes' => 60,
        'enabled_methods' => ['biometric', 'mobile', 'qr'],
        'ot_daily_cap_minutes' => 90,
        'confidence_threshold' => 85,
    ])->assertOk()
        ->assertJsonPath('geofence_required', true)
        ->assertJsonPath('kiosk_pin_required', true)
        ->assertJsonPath('qr_expiry_minutes', 60)
        ->assertJsonPath('ot_daily_cap_minutes', 90)
        ->assertJsonPath('confidence_threshold', 85);

    $setting = AttendanceSetting::first();
    expect($setting->geofence_required)->toBeTrue();
    expect($setting->enabled_methods)->toContain('biometric', 'mobile', 'qr');
    expect($setting->enabled_methods)->not->toContain('kiosk');
    expect($setting->confidence_threshold)->toBe(85);
});

test('update rejects out of range confidence threshold', function () {
    $tenant = createTenant();
    actingAsUser(['role' => UserRole::HR_ADMIN], $tenant);

    test()->getJson("http://{$tenant->subdomain}.ethr.test/api/v1/attendance/settings");

    test()->putJson("http://{$tenant->subdomain}.ethr.test/api/v1/attendance/settings", [
        'confidence_threshold' => 150,
    ])->assertUnprocessable();
});

test('the kiosk sound is tones until changed, and only off, tones or voice', function () {
    $tenant = createTenant();
    actingAsUser(['role' => UserRole::HR_ADMIN], $tenant);
    $url = "http://{$tenant->subdomain}.ethr.test/api/v1/attendance/settings";

    test()->getJson($url)->assertOk()->assertJsonPath('kiosk_sound', 'tones');

    test()->putJson($url, ['kiosk_sound' => 'voice'])
        ->assertOk()
        ->assertJsonPath('kiosk_sound', 'voice');

    test()->putJson($url, ['kiosk_sound' => 'loud'])->assertUnprocessable();
    expect(AttendanceSetting::first()->kiosk_sound)->toBe('voice');
});

test('update rejects invalid enabled methods', function () {
    $tenant = createTenant();
    actingAsUser(['role' => UserRole::HR_ADMIN], $tenant);

    test()->getJson("http://{$tenant->subdomain}.ethr.test/api/v1/attendance/settings");

    test()->putJson("http://{$tenant->subdomain}.ethr.test/api/v1/attendance/settings", [
        'enabled_methods' => ['biometric', 'invalid_method'],
    ])->assertUnprocessable();
});

test('update rejects out of range qr expiry', function () {
    $tenant = createTenant();
    actingAsUser(['role' => UserRole::HR_ADMIN], $tenant);

    test()->getJson("http://{$tenant->subdomain}.ethr.test/api/v1/attendance/settings");

    test()->putJson("http://{$tenant->subdomain}.ethr.test/api/v1/attendance/settings", [
        'qr_expiry_minutes' => 0,
    ])->assertUnprocessable();
});

// ── Settings Isolation ──

test('attendance settings are isolated per tenant', function () {
    $tenant1 = createTenant();
    $tenant2 = createTenant();

    AttendanceSetting::create([
        ...AttendanceSetting::defaults(),
        'tenant_id' => $tenant1->id,
        'geofence_required' => true,
    ]);

    AttendanceSetting::create([
        ...AttendanceSetting::defaults(),
        'tenant_id' => $tenant2->id,
        'geofence_required' => false,
    ]);

    actingAsUser(['role' => UserRole::HR_ADMIN], $tenant1);

    test()->getJson("http://{$tenant1->subdomain}.ethr.test/api/v1/attendance/settings")
        ->assertOk()
        ->assertJsonPath('geofence_required', true);
});

// ── Attendance start date (AR-ABS-11) ──

test('the attendance start date is empty until HR sets it, and the effective date follows the first punch', function () {
    $tenant = createTenant();
    actingAsUser(['role' => UserRole::HR_ADMIN], $tenant);
    $url = "http://{$tenant->subdomain}.ethr.test/api/v1/attendance/settings";

    test()->getJson($url)->assertOk()
        ->assertJsonPath('attendance_start_date', null)
        ->assertJsonPath('attendance_start_date_effective', null);

    $employee = Employee::factory()->create(['tenant_id' => $tenant->id]);
    AttendanceRecord::factory()->create(['tenant_id' => $tenant->id, 'employee_id' => $employee->id, 'date' => '2026-10-13']);
    app(AbsenceWindow::class)->forget();

    test()->getJson($url)->assertOk()
        ->assertJsonPath('attendance_start_date', null)
        ->assertJsonPath('attendance_start_date_effective', '2026-10-13');
});

test('HR sets and clears the attendance start date', function () {
    $tenant = createTenant();
    actingAsUser(['role' => UserRole::HR_ADMIN], $tenant);
    $url = "http://{$tenant->subdomain}.ethr.test/api/v1/attendance/settings";

    test()->putJson($url, ['attendance_start_date' => '2026-10-15'])->assertOk()
        ->assertJsonPath('attendance_start_date', '2026-10-15')
        ->assertJsonPath('attendance_start_date_effective', '2026-10-15');

    expect(AttendanceSetting::first()->attendance_start_date->format('Y-m-d'))->toBe('2026-10-15');

    test()->putJson($url, ['attendance_start_date' => null])->assertOk()
        ->assertJsonPath('attendance_start_date', null)
        ->assertJsonPath('attendance_start_date_effective', null);

    expect(AttendanceSetting::first()->attendance_start_date)->toBeNull();
});

test('a future attendance start date is accepted, a badly formed one is not', function () {
    $tenant = createTenant();
    actingAsUser(['role' => UserRole::HR_ADMIN], $tenant);
    $url = "http://{$tenant->subdomain}.ethr.test/api/v1/attendance/settings";

    test()->putJson($url, ['attendance_start_date' => '2099-01-01'])->assertOk()
        ->assertJsonPath('attendance_start_date', '2099-01-01');

    foreach (['15/10/2026', '2026-13-40', 'tomorrow', '2026-10-15 10:00'] as $bad) {
        test()->putJson($url, ['attendance_start_date' => $bad])->assertUnprocessable()
            ->assertJsonValidationErrors('attendance_start_date');
    }
});

test('one organisation\'s attendance start date does not reach another', function () {
    $tenant = createTenant();
    $other = createTenant();
    AttendanceSetting::create(array_merge(AttendanceSetting::defaults(), ['tenant_id' => $other->id, 'attendance_start_date' => '2026-01-01']));
    actingAsUser(['role' => UserRole::HR_ADMIN], $tenant);

    test()->getJson("http://{$tenant->subdomain}.ethr.test/api/v1/attendance/settings")->assertOk()
        ->assertJsonPath('attendance_start_date', null)
        ->assertJsonPath('attendance_start_date_effective', null);
});

test('saving the attendance start date moves the dashboard cache version, saving something else does not', function () {
    $tenant = createTenant();
    actingAsUser(['role' => UserRole::HR_ADMIN], $tenant);
    $url = "http://{$tenant->subdomain}.ethr.test/api/v1/attendance/settings";
    $before = DashboardCacheVersion::current($tenant->id);

    test()->putJson($url, ['qr_expiry_minutes' => 45])->assertOk();
    expect(DashboardCacheVersion::current($tenant->id))->toBe($before);

    test()->putJson($url, ['attendance_start_date' => '2026-10-01'])->assertOk();
    expect(DashboardCacheVersion::current($tenant->id))->toBe($before + 1);
});
