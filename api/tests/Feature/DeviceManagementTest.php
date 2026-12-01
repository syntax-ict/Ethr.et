<?php

declare(strict_types=1);

use App\Enums\UserRole;
use App\Models\AttendanceRecord;
use App\Models\Branch;
use App\Models\Device;
use App\Models\DeviceInboundPunch;
use App\Models\DeviceSyncLog;
use App\Models\Employee;
use App\Models\Tenant;
use App\Models\UnmatchedDevicePunch;
use App\Services\CurrentTenant;
use App\Services\Device\DeviceManager;
use App\Services\Device\HikvisionAdapter;
use App\Services\Device\ZktecoAdapter;
use Illuminate\Support\Carbon;

// ── Device CRUD ──

test('tenant admin can list devices', function () {
    $tenant = createTenant();
    $user = actingAsUser(['role' => UserRole::TENANT_ADMIN], $tenant);

    $branch = Branch::factory()->create(['tenant_id' => $tenant->id]);
    Device::factory()->count(3)->create(['tenant_id' => $tenant->id, 'branch_id' => $branch->id]);

    $response = test()->getJson("http://{$tenant->subdomain}.ethr.test/api/v1/devices");

    $response->assertOk()
        ->assertJsonCount(3, 'data');
});

test('hr admin can list devices', function () {
    $tenant = createTenant();
    $user = actingAsUser(['role' => UserRole::HR_ADMIN], $tenant);

    $branch = Branch::factory()->create(['tenant_id' => $tenant->id]);
    Device::factory()->count(2)->create(['tenant_id' => $tenant->id, 'branch_id' => $branch->id]);

    $response = test()->getJson("http://{$tenant->subdomain}.ethr.test/api/v1/devices");

    $response->assertOk()
        ->assertJsonCount(2, 'data');
});

test('employee cannot list devices', function () {
    $tenant = createTenant();
    $employee = Employee::factory()->create(['tenant_id' => $tenant->id]);
    $user = createUser(['role' => UserRole::EMPLOYEE, 'employee_id' => $employee->id], $tenant);
    test()->actingAs($user);

    test()->getJson("http://{$tenant->subdomain}.ethr.test/api/v1/devices")
        ->assertForbidden();
});

test('a mock device registers with a minimal non-schema connection_config', function () {
    $tenant = createTenant();
    actingAsUser(['role' => UserRole::TENANT_ADMIN], $tenant);
    $branch = Branch::factory()->create(['tenant_id' => $tenant->id]);

    // Regression: keys with no explicit FormRequest rule used to be stripped by
    // validated(), storing NULL into the non-null connection_config column → 500.
    test()->postJson("http://{$tenant->subdomain}.ethr.test/api/v1/devices", [
        'name' => 'Simulator',
        'adapter_type' => 'mock',
        'branch_public_id' => $branch->public_id,
        'connection_config' => ['mode' => 'simulator'],
    ])->assertStatus(201)->assertJsonPath('adapter_type', 'mock');

    $device = Device::where('tenant_id', $tenant->id)->where('name', 'Simulator')->first();
    expect($device->connection_config)->toBe(['mode' => 'simulator']);
});

// QA 2026-11-14, D-3: a device registered with no branch was refused as "The
// branch public id field is required.", the field's internal name.
test('a device with no branch is refused in words a person reads', function () {
    $tenant = createTenant();
    actingAsUser(['role' => UserRole::TENANT_ADMIN], $tenant);

    test()->postJson("http://{$tenant->subdomain}.ethr.test/api/v1/devices", [
        'name' => 'Front door',
        'adapter_type' => 'mock',
        'connection_config' => ['mode' => 'simulator'],
    ])->assertStatus(422)
        ->assertJsonPath('errors.branch_public_id.0', 'The branch field is required.');
});

// Production, 2026-10-12 (attendance QA A3): "Mock (Simulator)" was the
// Register form's default, and one pull fabricated biometric punches for real
// employees. Outside development and tests it is refused, and an existing one
// pulls nothing.
test('the device simulator is refused outside development and tests', function () {
    $tenant = createTenant();
    actingAsUser(['role' => UserRole::TENANT_ADMIN], $tenant);
    $branch = Branch::factory()->create(['tenant_id' => $tenant->id]);
    app()->detectEnvironment(fn () => 'production');

    try {
        test()->postJson("http://{$tenant->subdomain}.ethr.test/api/v1/devices", [
            'name' => 'Simulator',
            'adapter_type' => 'mock',
            'branch_public_id' => $branch->public_id,
            'connection_config' => ['mode' => 'simulator'],
        ])->assertStatus(422)->assertJsonValidationErrors('adapter_type');

        // Nor can a real device be turned into one.
        $device = Device::factory()->create([
            'tenant_id' => $tenant->id,
            'branch_id' => $branch->id,
            'adapter_type' => 'zkteco',
        ]);
        test()->putJson("http://{$tenant->subdomain}.ethr.test/api/v1/devices/{$device->public_id}", [
            'adapter_type' => 'mock',
        ])->assertStatus(422)->assertJsonValidationErrors('adapter_type');

        expect(Device::where('tenant_id', $tenant->id)->where('adapter_type', 'mock')->exists())->toBeFalse();
    } finally {
        app()->detectEnvironment(fn () => 'testing');
    }
});

test('a simulator registered earlier fabricates nothing outside development and tests', function () {
    $tenant = createTenant();
    $branch = Branch::factory()->create(['tenant_id' => $tenant->id]);
    Employee::factory()->count(3)->create(['tenant_id' => $tenant->id]);
    $device = Device::factory()->create([
        'tenant_id' => $tenant->id,
        'branch_id' => $branch->id,
        'adapter_type' => 'mock',
    ]);
    app()->detectEnvironment(fn () => 'production');

    try {
        expect(app(DeviceManager::class)->adapter($device)->pullEvents($device))->toBe([]);
    } finally {
        app()->detectEnvironment(fn () => 'testing');
    }
});

test('a generic device preserves adapter-specific config keys', function () {
    $tenant = createTenant();
    actingAsUser(['role' => UserRole::TENANT_ADMIN], $tenant);
    $branch = Branch::factory()->create(['tenant_id' => $tenant->id]);

    test()->postJson("http://{$tenant->subdomain}.ethr.test/api/v1/devices", [
        'name' => 'Anviz Gate',
        'adapter_type' => 'generic',
        'branch_public_id' => $branch->public_id,
        'connection_config' => [
            'base_url' => 'https://anviz.local:8080',
            'mapping' => ['user_id' => 'id', 'name' => 'full_name'],
            'auth' => ['type' => 'bearer', 'token' => 'secret'],
        ],
    ])->assertStatus(201);

    $device = Device::where('tenant_id', $tenant->id)->where('name', 'Anviz Gate')->first();
    // The mapping/auth keys (no explicit rule) survive rather than being stripped.
    expect($device->connection_config['mapping']['user_id'])->toBe('id');
    expect($device->connection_config['auth']['type'])->toBe('bearer');
});

test('tenant admin can register a device', function () {
    $tenant = createTenant();
    $user = actingAsUser(['role' => UserRole::TENANT_ADMIN], $tenant);
    $branch = Branch::factory()->create(['tenant_id' => $tenant->id]);

    $response = test()->postJson("http://{$tenant->subdomain}.ethr.test/api/v1/devices", [
        'name' => 'Main Entrance Terminal',
        'adapter_type' => 'hikvision',
        'branch_public_id' => $branch->public_id,
        'serial_number' => 'SN-12345678',
        'connection_config' => [
            'ip' => '192.168.1.100',
            'port' => 80,
            'username' => 'admin',
            'password' => 'pass123',
        ],
    ]);

    $response->assertStatus(201)
        ->assertJsonPath('name', 'Main Entrance Terminal')
        ->assertJsonPath('adapter_type', 'hikvision')
        ->assertJsonPath('status', 'pending')
        ->assertJsonMissingPath('id');
});

test('a sync interval under five minutes is refused, on register and on update', function () {
    $tenant = createTenant();
    actingAsUser(['role' => UserRole::TENANT_ADMIN], $tenant);
    $branch = Branch::factory()->create(['tenant_id' => $tenant->id]);
    $device = Device::factory()->create(['tenant_id' => $tenant->id, 'branch_id' => $branch->id]);
    $base = "http://{$tenant->subdomain}.ethr.test/api/v1/devices";

    foreach ([1, 4] as $minutes) {
        test()->postJson($base, [
            'name' => 'Interval terminal',
            'adapter_type' => 'mock',
            'branch_public_id' => $branch->public_id,
            'connection_config' => ['ip' => '192.168.1.100', 'port' => 80],
            'sync_interval_minutes' => $minutes,
        ])->assertStatus(422)->assertJsonValidationErrors('sync_interval_minutes');

        test()->putJson("{$base}/{$device->public_id}", ['sync_interval_minutes' => $minutes])
            ->assertStatus(422)->assertJsonValidationErrors('sync_interval_minutes');
    }

    foreach ([5, 1440] as $minutes) {
        test()->putJson("{$base}/{$device->public_id}", ['sync_interval_minutes' => $minutes])
            ->assertOk()->assertJsonPath('sync_interval_minutes', $minutes);
    }
});

test('a device stored with an interval under five minutes reads, shows and waits as five', function () {
    Carbon::setTestNow(Carbon::parse('2026-11-17 09:00:00', 'UTC'));
    $tenant = createTenant();
    actingAsUser(['role' => UserRole::TENANT_ADMIN], $tenant);
    $branch = Branch::factory()->create(['tenant_id' => $tenant->id]);
    $device = Device::factory()->create([
        'tenant_id' => $tenant->id,
        'branch_id' => $branch->id,
        'auto_sync' => true,
        'last_sync_at' => now(),
    ]);
    Device::withoutGlobalScopes()->whereKey($device->getKey())->toBase()->update(['sync_interval_minutes' => 1]);
    $device = Device::withoutGlobalScopes()->findOrFail($device->getKey());

    expect($device->sync_interval_minutes)->toBe(5);

    test()->getJson("http://{$tenant->subdomain}.ethr.test/api/v1/devices/{$device->public_id}")
        ->assertOk()->assertJsonPath('sync_interval_minutes', 5);

    Carbon::setTestNow(Carbon::parse('2026-11-17 09:04:00', 'UTC'));
    expect($device->isDueForSync())->toBeFalse();

    Carbon::setTestNow(Carbon::parse('2026-11-17 09:05:01', 'UTC'));
    expect($device->isDueForSync())->toBeTrue();

    Carbon::setTestNow();
});

test('hr admin cannot register a device', function () {
    $tenant = createTenant();
    $user = actingAsUser(['role' => UserRole::HR_ADMIN], $tenant);
    $branch = Branch::factory()->create(['tenant_id' => $tenant->id]);

    test()->postJson("http://{$tenant->subdomain}.ethr.test/api/v1/devices", [
        'name' => 'Test',
        'adapter_type' => 'hikvision',
        'branch_public_id' => $branch->public_id,
        'connection_config' => ['ip' => '1.2.3.4', 'port' => 80],
    ])->assertForbidden();
});

test('can view single device', function () {
    $tenant = createTenant();
    $user = actingAsUser(['role' => UserRole::HR_ADMIN], $tenant);

    $branch = Branch::factory()->create(['tenant_id' => $tenant->id]);
    $device = Device::factory()->create([
        'tenant_id' => $tenant->id,
        'branch_id' => $branch->id,
    ]);

    $response = test()->getJson("http://{$tenant->subdomain}.ethr.test/api/v1/devices/{$device->public_id}");

    $response->assertOk()
        ->assertJsonPath('public_id', $device->public_id)
        ->assertJsonMissingPath('id')
        ->assertJsonMissingPath('connection_config');
});

test('tenant admin can update a device', function () {
    $tenant = createTenant();
    $user = actingAsUser(['role' => UserRole::TENANT_ADMIN], $tenant);

    $branch = Branch::factory()->create(['tenant_id' => $tenant->id]);
    $device = Device::factory()->create([
        'tenant_id' => $tenant->id,
        'branch_id' => $branch->id,
        'name' => 'Old Name',
    ]);

    $response = test()->putJson("http://{$tenant->subdomain}.ethr.test/api/v1/devices/{$device->public_id}", [
        'name' => 'Updated Name',
    ]);

    $response->assertOk()
        ->assertJsonPath('name', 'Updated Name');
});

// DeviceResource never returns connection_config — it holds device credentials —
// so the edit form cannot resend them. Replacing the stored config wholesale
// silently wiped them whenever an operator re-entered only the address.
test('updating the address keeps stored device credentials that were not resent', function () {
    $tenant = createTenant();
    actingAsUser(['role' => UserRole::TENANT_ADMIN], $tenant);
    $branch = Branch::factory()->create(['tenant_id' => $tenant->id]);
    $device = Device::factory()->create([
        'tenant_id' => $tenant->id,
        'branch_id' => $branch->id,
        'adapter_type' => 'hikvision',
        'connection_config' => ['ip' => '203.0.113.5', 'port' => 80, 'username' => 'admin', 'password' => 'secret'],
    ]);

    test()->putJson("http://{$tenant->subdomain}.ethr.test/api/v1/devices/{$device->public_id}", [
        'connection_config' => ['ip' => '203.0.113.9', 'port' => 8080],
    ])->assertOk();

    expect($device->fresh()->connection_config)->toBe([
        'ip' => '203.0.113.9', 'port' => 8080, 'username' => 'admin', 'password' => 'secret',
    ]);
});

test('a connection_config key sent as null clears the stored value', function () {
    $tenant = createTenant();
    actingAsUser(['role' => UserRole::TENANT_ADMIN], $tenant);
    $branch = Branch::factory()->create(['tenant_id' => $tenant->id]);
    $device = Device::factory()->create([
        'tenant_id' => $tenant->id,
        'branch_id' => $branch->id,
        'adapter_type' => 'hikvision',
        'connection_config' => ['ip' => '203.0.113.5', 'port' => 80, 'username' => 'admin', 'password' => 'secret'],
    ]);

    test()->putJson("http://{$tenant->subdomain}.ethr.test/api/v1/devices/{$device->public_id}", [
        'connection_config' => ['ip' => '203.0.113.5', 'port' => 80, 'password' => null],
    ])->assertOk();

    expect($device->fresh()->connection_config)
        ->toMatchArray(['username' => 'admin', 'password' => null]);
});

test('changing the adapter replaces the connection config instead of merging it', function () {
    $tenant = createTenant();
    actingAsUser(['role' => UserRole::TENANT_ADMIN], $tenant);
    $branch = Branch::factory()->create(['tenant_id' => $tenant->id]);
    $device = Device::factory()->create([
        'tenant_id' => $tenant->id,
        'branch_id' => $branch->id,
        'adapter_type' => 'suprema',
        'connection_config' => ['ip' => '203.0.113.5', 'port' => 443, 'api_key' => 'suprema-key'],
    ]);

    test()->putJson("http://{$tenant->subdomain}.ethr.test/api/v1/devices/{$device->public_id}", [
        'adapter_type' => 'zkteco',
        'connection_config' => ['ip' => '203.0.113.7', 'port' => 4370],
    ])->assertOk();

    expect($device->fresh()->connection_config)->toBe(['ip' => '203.0.113.7', 'port' => 4370]);
});

test('tenant admin can delete a device', function () {
    $tenant = createTenant();
    $user = actingAsUser(['role' => UserRole::TENANT_ADMIN], $tenant);

    $branch = Branch::factory()->create(['tenant_id' => $tenant->id]);
    $device = Device::factory()->create([
        'tenant_id' => $tenant->id,
        'branch_id' => $branch->id,
    ]);

    test()->deleteJson("http://{$tenant->subdomain}.ethr.test/api/v1/devices/{$device->public_id}")
        ->assertNoContent();

    expect(Device::find($device->id))->toBeNull();
});

test('device creation requires valid adapter type', function () {
    $tenant = createTenant();
    $user = actingAsUser(['role' => UserRole::TENANT_ADMIN], $tenant);
    $branch = Branch::factory()->create(['tenant_id' => $tenant->id]);

    test()->postJson("http://{$tenant->subdomain}.ethr.test/api/v1/devices", [
        'name' => 'Test',
        'adapter_type' => 'invalid_type',
        'branch_public_id' => $branch->public_id,
        'connection_config' => ['ip' => '1.2.3.4', 'port' => 80],
    ])->assertStatus(422)
        ->assertJsonValidationErrors(['adapter_type']);
});

test('device creation requires connection config', function () {
    $tenant = createTenant();
    $user = actingAsUser(['role' => UserRole::TENANT_ADMIN], $tenant);
    $branch = Branch::factory()->create(['tenant_id' => $tenant->id]);

    test()->postJson("http://{$tenant->subdomain}.ethr.test/api/v1/devices", [
        'name' => 'Test',
        'adapter_type' => 'hikvision',
        'branch_public_id' => $branch->public_id,
    ])->assertStatus(422)
        ->assertJsonValidationErrors(['connection_config']);
});

// ── Device Search & Filter ──

test('can search devices by name', function () {
    $tenant = createTenant();
    $user = actingAsUser(['role' => UserRole::HR_ADMIN], $tenant);
    $branch = Branch::factory()->create(['tenant_id' => $tenant->id]);

    Device::factory()->create(['tenant_id' => $tenant->id, 'branch_id' => $branch->id, 'name' => 'Main Entrance']);
    Device::factory()->create(['tenant_id' => $tenant->id, 'branch_id' => $branch->id, 'name' => 'Back Door']);

    $response = test()->getJson("http://{$tenant->subdomain}.ethr.test/api/v1/devices?search=Main");

    $response->assertOk()
        ->assertJsonCount(1, 'data');
});

test('can filter devices by status', function () {
    $tenant = createTenant();
    $user = actingAsUser(['role' => UserRole::HR_ADMIN], $tenant);
    $branch = Branch::factory()->create(['tenant_id' => $tenant->id]);

    Device::factory()->create(['tenant_id' => $tenant->id, 'branch_id' => $branch->id, 'status' => 'online']);
    Device::factory()->offline()->create(['tenant_id' => $tenant->id, 'branch_id' => $branch->id]);

    $response = test()->getJson("http://{$tenant->subdomain}.ethr.test/api/v1/devices?filter[status]=offline");

    $response->assertOk()
        ->assertJsonCount(1, 'data');
});

test('can filter devices by adapter type', function () {
    $tenant = createTenant();
    $user = actingAsUser(['role' => UserRole::HR_ADMIN], $tenant);
    $branch = Branch::factory()->create(['tenant_id' => $tenant->id]);

    Device::factory()->hikvision()->create(['tenant_id' => $tenant->id, 'branch_id' => $branch->id]);
    Device::factory()->hikvision()->create(['tenant_id' => $tenant->id, 'branch_id' => $branch->id]);
    Device::factory()->zkteco()->create(['tenant_id' => $tenant->id, 'branch_id' => $branch->id]);

    $response = test()->getJson("http://{$tenant->subdomain}.ethr.test/api/v1/devices?filter[adapter_type]=hikvision");

    $response->assertOk()
        ->assertJsonCount(2, 'data');
});

// ── Device Dashboard ──

test('hr admin can view device dashboard', function () {
    $tenant = createTenant();
    $user = actingAsUser(['role' => UserRole::HR_ADMIN], $tenant);
    $branch = Branch::factory()->create(['tenant_id' => $tenant->id]);

    Device::factory()->create(['tenant_id' => $tenant->id, 'branch_id' => $branch->id, 'status' => 'online']);
    Device::factory()->offline()->create(['tenant_id' => $tenant->id, 'branch_id' => $branch->id]);
    Device::factory()->create(['tenant_id' => $tenant->id, 'branch_id' => $branch->id, 'status' => 'pending']);

    $response = test()->getJson("http://{$tenant->subdomain}.ethr.test/api/v1/devices/dashboard");

    $response->assertOk()
        ->assertJsonStructure(['total', 'online', 'offline', 'error', 'pending', 'events_today'])
        ->assertJsonPath('total', 3)
        ->assertJsonPath('online', 1)
        ->assertJsonPath('offline', 1)
        ->assertJsonPath('pending', 1);
});

test('the dashboard counts a device that is not connected yet as pending, in the total', function () {
    $tenant = createTenant();
    $user = actingAsUser(['role' => UserRole::HR_ADMIN], $tenant);
    $branch = Branch::factory()->create(['tenant_id' => $tenant->id]);

    Device::factory()->create(['tenant_id' => $tenant->id, 'branch_id' => $branch->id, 'status' => 'pending']);

    test()->getJson("http://{$tenant->subdomain}.ethr.test/api/v1/devices/dashboard")
        ->assertOk()
        ->assertJsonPath('total', 1)
        ->assertJsonPath('online', 0)
        ->assertJsonPath('pending', 1);
});

test('the dashboard counts a quiet terminal under quiet, not under online or offline', function () {
    $tenant = createTenant();
    actingAsUser(['role' => UserRole::HR_ADMIN], $tenant);
    $branch = Branch::factory()->create(['tenant_id' => $tenant->id]);

    Device::factory()->create(['tenant_id' => $tenant->id, 'branch_id' => $branch->id, 'status' => 'quiet', 'last_sync_at' => now()->subHours(2)]);

    test()->getJson("http://{$tenant->subdomain}.ethr.test/api/v1/devices/dashboard")
        ->assertOk()
        ->assertJsonPath('total', 1)
        ->assertJsonPath('online', 0)
        ->assertJsonPath('offline', 0)
        ->assertJsonPath('quiet', 1);
});

test('the dashboard last sync ignores the logs of a removed device', function () {
    $tenant = createTenant();
    $user = actingAsUser(['role' => UserRole::HR_ADMIN], $tenant);
    $branch = Branch::factory()->create(['tenant_id' => $tenant->id]);

    $kept = Device::factory()->create(['tenant_id' => $tenant->id, 'branch_id' => $branch->id, 'status' => 'pending', 'last_sync_at' => null]);
    $removed = Device::factory()->create(['tenant_id' => $tenant->id, 'branch_id' => $branch->id, 'last_sync_at' => now()->subDays(30)]);
    DeviceSyncLog::create([
        'tenant_id' => $tenant->id,
        'device_id' => $removed->id,
        'status' => 'success',
        'triggered_by' => 'schedule',
    ]);
    $removed->delete();

    test()->getJson("http://{$tenant->subdomain}.ethr.test/api/v1/devices/dashboard")
        ->assertOk()
        ->assertJsonPath('total', 1)
        ->assertJsonPath('last_sync_at', null)
        ->assertJsonPath('sync_stats_24h.success', 0);

    expect($kept->fresh()->last_sync_at)->toBeNull();
});

test('the dashboard last sync is the newest last_sync_at of a device, including one that only sends', function () {
    $tenant = createTenant();
    $user = actingAsUser(['role' => UserRole::HR_ADMIN], $tenant);
    $branch = Branch::factory()->create(['tenant_id' => $tenant->id]);

    $older = now()->subDays(2)->startOfSecond();
    $newer = now()->subMinutes(5)->startOfSecond();

    Device::factory()->create(['tenant_id' => $tenant->id, 'branch_id' => $branch->id, 'last_sync_at' => $older]);
    Device::factory()->create(['tenant_id' => $tenant->id, 'branch_id' => $branch->id, 'last_sync_at' => $newer]);
    Device::factory()->create(['tenant_id' => $tenant->id, 'branch_id' => $branch->id, 'last_sync_at' => null]);

    $response = test()->getJson("http://{$tenant->subdomain}.ethr.test/api/v1/devices/dashboard");

    $response->assertOk();
    expect(Carbon::parse($response->json('last_sync_at'))->equalTo($newer))->toBeTrue();
});

test('the dashboard 24 hour sync counts only the logs of devices that still exist', function () {
    $tenant = createTenant();
    $user = actingAsUser(['role' => UserRole::HR_ADMIN], $tenant);
    $branch = Branch::factory()->create(['tenant_id' => $tenant->id]);

    $kept = Device::factory()->create(['tenant_id' => $tenant->id, 'branch_id' => $branch->id]);
    $removed = Device::factory()->create(['tenant_id' => $tenant->id, 'branch_id' => $branch->id]);

    foreach ([$kept, $removed, $removed] as $device) {
        DeviceSyncLog::create([
            'tenant_id' => $tenant->id,
            'device_id' => $device->id,
            'status' => 'success',
            'triggered_by' => 'schedule',
        ]);
    }
    $removed->delete();

    test()->getJson("http://{$tenant->subdomain}.ethr.test/api/v1/devices/dashboard")
        ->assertOk()
        ->assertJsonPath('sync_stats_24h.success', 1);
});

function heldPunch(Tenant $tenant, Device $device, string $badge, string $key, array $extra = []): UnmatchedDevicePunch
{
    return UnmatchedDevicePunch::create([
        'tenant_id' => $tenant->id,
        'device_id' => $device->id,
        'badge' => $badge,
        'punch_type' => 'check_in',
        'occurred_raw' => '2026-11-16 08:00:00',
        'idempotency_key' => $key,
        'status' => UnmatchedDevicePunch::PENDING,
        ...$extra,
    ]);
}

function inboundPunch(Tenant $tenant, Device $device, string $key, array $extra = []): DeviceInboundPunch
{
    return DeviceInboundPunch::create([
        'tenant_id' => $tenant->id,
        'device_id' => $device->id,
        'badge' => '7001',
        'punch_type' => 'check_in',
        'occurred_raw' => '2026-11-16 08:00:00',
        'idempotency_key' => $key,
        'processed_at' => null,
        ...$extra,
    ]);
}

test('the dashboard counts held punches of today and leaves out a dismissed or replayed one', function () {
    $tenant = createTenant();
    $user = actingAsUser(['role' => UserRole::HR_ADMIN], $tenant);
    $branch = Branch::factory()->create(['tenant_id' => $tenant->id]);
    $device = Device::factory()->create(['tenant_id' => $tenant->id, 'branch_id' => $branch->id]);

    heldPunch($tenant, $device, '7001', 'k1');
    heldPunch($tenant, $device, '7002', 'k2', ['status' => UnmatchedDevicePunch::DISMISSED]);
    heldPunch($tenant, $device, '7003', 'k3', ['status' => UnmatchedDevicePunch::REPLAYED]);

    test()->getJson("http://{$tenant->subdomain}.ethr.test/api/v1/devices/dashboard")
        ->assertOk()
        ->assertJsonPath('punches_today.held', 1)
        ->assertJsonPath('unmatched.badges', 1)
        ->assertJsonPath('unmatched.punches', 1);
});

test('the dashboard counts two punches of one badge on one device as one badge', function () {
    $tenant = createTenant();
    $user = actingAsUser(['role' => UserRole::HR_ADMIN], $tenant);
    $branch = Branch::factory()->create(['tenant_id' => $tenant->id]);
    $device = Device::factory()->create(['tenant_id' => $tenant->id, 'branch_id' => $branch->id]);
    $other = Device::factory()->create(['tenant_id' => $tenant->id, 'branch_id' => $branch->id]);

    heldPunch($tenant, $device, '7001', 'k1');
    heldPunch($tenant, $device, '7001', 'k2');
    heldPunch($tenant, $other, '7001', 'k3');

    test()->getJson("http://{$tenant->subdomain}.ethr.test/api/v1/devices/dashboard")
        ->assertOk()
        ->assertJsonPath('unmatched.badges', 2)
        ->assertJsonPath('unmatched.punches', 3)
        ->assertJsonPath('punches_today.held', 3);
});

test('the dashboard does not count held or waiting punches of another organisation or a removed device', function () {
    $tenant = createTenant();
    $user = actingAsUser(['role' => UserRole::HR_ADMIN], $tenant);
    $branch = Branch::factory()->create(['tenant_id' => $tenant->id]);
    $removed = Device::factory()->create(['tenant_id' => $tenant->id, 'branch_id' => $branch->id]);
    Device::factory()->create(['tenant_id' => $tenant->id, 'branch_id' => $branch->id]);

    heldPunch($tenant, $removed, '7001', 'k1');
    inboundPunch($tenant, $removed, 'i1');
    $removed->delete();

    $stranger = Tenant::factory()->create();
    $strangerBranch = Branch::factory()->create(['tenant_id' => $stranger->id]);
    $strangerDevice = Device::factory()->create(['tenant_id' => $stranger->id, 'branch_id' => $strangerBranch->id]);
    heldPunch($stranger, $strangerDevice, '9001', 'k2');
    inboundPunch($stranger, $strangerDevice, 'i2');

    app(CurrentTenant::class)->set($tenant);

    test()->getJson("http://{$tenant->subdomain}.ethr.test/api/v1/devices/dashboard")
        ->assertOk()
        ->assertJsonPath('punches_today.held', 0)
        ->assertJsonPath('punches_today.waiting', 0)
        ->assertJsonPath('unmatched.badges', 0)
        ->assertJsonPath('unmatched.punches', 0);
});

test('the dashboard counts a pushed punch the queue has not worked yet as waiting', function () {
    $tenant = createTenant();
    $user = actingAsUser(['role' => UserRole::HR_ADMIN], $tenant);
    $branch = Branch::factory()->create(['tenant_id' => $tenant->id]);
    $device = Device::factory()->create(['tenant_id' => $tenant->id, 'branch_id' => $branch->id]);

    inboundPunch($tenant, $device, 'i1');
    inboundPunch($tenant, $device, 'i2', ['processed_at' => now()]);

    test()->getJson("http://{$tenant->subdomain}.ethr.test/api/v1/devices/dashboard")
        ->assertOk()
        ->assertJsonPath('punches_today.waiting', 1)
        ->assertJsonPath('punches_today.recorded', 0);
});

test('the dashboard counts events by the organisation day, not the UTC date', function () {
    // 22:30 UTC on the 16th is 01:30 on the 17th in Addis Ababa.
    Carbon::setTestNow(Carbon::parse('2026-11-16 22:30:00', 'UTC'));

    try {
        $tenant = createTenant(['timezone' => 'Africa/Addis_Ababa']);
        $user = actingAsUser(['role' => UserRole::HR_ADMIN], $tenant);
        $branch = Branch::factory()->create(['tenant_id' => $tenant->id]);
        $device = Device::factory()->create(['tenant_id' => $tenant->id, 'branch_id' => $branch->id]);

        foreach (['2026-11-17', '2026-11-16'] as $date) {
            AttendanceRecord::factory()->create([
                'tenant_id' => $tenant->id,
                'employee_id' => Employee::factory()->create(['tenant_id' => $tenant->id])->id,
                'device_id' => $device->id,
                'source' => 'biometric',
                'date' => $date,
            ]);
        }

        test()->getJson("http://{$tenant->subdomain}.ethr.test/api/v1/devices/dashboard")
            ->assertOk()
            ->assertJsonPath('events_today', 1)
            ->assertJsonPath('punches_today.recorded', 1);
    } finally {
        Carbon::setTestNow();
    }
});

// ── Device Manager ──

test('device manager returns correct adapter for hikvision', function () {
    $manager = new DeviceManager;

    $device = Device::factory()->hikvision()->make();
    $adapter = $manager->adapter($device);

    expect($adapter)->toBeInstanceOf(HikvisionAdapter::class);
});

test('device manager returns correct adapter for zkteco', function () {
    $manager = new DeviceManager;

    $device = Device::factory()->zkteco()->make();
    $adapter = $manager->adapter($device);

    expect($adapter)->toBeInstanceOf(ZktecoAdapter::class);
});

test('device manager throws for unknown adapter type', function () {
    $manager = new DeviceManager;

    $device = Device::factory()->make(['adapter_type' => 'unknown']);
    $manager->adapter($device);
})->throws(InvalidArgumentException::class);

// ── Webhook Endpoints ──

test('hikvision webhook processes event for known employee', function () {
    $tenant = createTenant();
    $user = actingAsUser(['role' => UserRole::TENANT_ADMIN], $tenant);

    $branch = Branch::factory()->create(['tenant_id' => $tenant->id]);
    $device = Device::factory()->hikvision()->create([
        'tenant_id' => $tenant->id,
        'branch_id' => $branch->id,
        'serial_number' => 'HIK-SN-001',
        'webhook_token' => 'hik-secret-token',
    ]);
    $employee = Employee::factory()->create([
        'tenant_id' => $tenant->id,
        'badge_number' => 'BADGE001',
    ]);

    $response = test()->withHeader('X-Webhook-Token', 'hik-secret-token')
        ->postJson("http://{$tenant->subdomain}.ethr.test/api/v1/devices/webhook/hikvision", [
            'AccessControllerEvent' => [
                'deviceSerialNo' => 'HIK-SN-001',
                'employeeNoString' => 'BADGE001',
                'time' => now()->toIso8601String(),
                'eventType' => 1,
            ],
        ]);

    $response->assertOk()
        ->assertJsonPath('status', 'accepted');

    $this->assertDatabaseHas('attendance_records', [
        'employee_id' => $employee->id,
        'source' => 'biometric',
    ]);
});

test('hikvision webhook rejects unknown device', function () {
    $tenant = createTenant();
    $user = actingAsUser(['role' => UserRole::TENANT_ADMIN], $tenant);

    $response = test()->postJson("http://{$tenant->subdomain}.ethr.test/api/v1/devices/webhook/hikvision", [
        'AccessControllerEvent' => [
            'deviceSerialNo' => 'UNKNOWN-SN',
            'employeeNoString' => 'BADGE001',
            'time' => now()->toIso8601String(),
        ],
    ]);

    $response->assertStatus(401)
        ->assertJsonPath('status', 'unauthorized');
});

// ── F-1: webhook authentication hardening ──

test('hikvision webhook rejects a serial-only call when the device has a token', function () {
    $tenant = createTenant();
    $branch = Branch::factory()->create(['tenant_id' => $tenant->id]);
    Device::factory()->hikvision()->create([
        'tenant_id' => $tenant->id,
        'branch_id' => $branch->id,
        'serial_number' => 'HIK-SN-TOKEN',
        'webhook_token' => 'the-real-token',
    ]);
    Employee::factory()->create(['tenant_id' => $tenant->id, 'badge_number' => 'BADGE-F1']);

    // No token supplied — a device that has one must not be reachable by serial.
    $response = test()->postJson("http://{$tenant->subdomain}.ethr.test/api/v1/devices/webhook/hikvision", [
        'AccessControllerEvent' => [
            'deviceSerialNo' => 'HIK-SN-TOKEN',
            'employeeNoString' => 'BADGE-F1',
            'time' => now()->toIso8601String(),
        ],
    ]);

    $response->assertStatus(401)->assertJsonPath('status', 'unauthorized');
    $this->assertDatabaseMissing('attendance_records', ['source' => 'biometric']);
});

test('zkteco webhook allows a token-less device only from an allowlisted IP', function () {
    $tenant = createTenant();
    $branch = Branch::factory()->create(['tenant_id' => $tenant->id]);
    Device::factory()->zkteco()->create([
        'tenant_id' => $tenant->id,
        'branch_id' => $branch->id,
        'serial_number' => 'ZK-LEGACY',
        'webhook_token' => null,
        'webhook_ip_allowlist' => ['203.0.113.5'],
    ]);
    $employee = Employee::factory()->create(['tenant_id' => $tenant->id, 'employee_code' => 'EMP-LEGACY']);

    $payload = [
        'sn' => 'ZK-LEGACY',
        'records' => [['pin' => 'EMP-LEGACY', 'timestamp' => now()->toIso8601String(), 'punch' => 0]],
    ];

    // From an allowlisted source IP → accepted.
    test()->withServerVariables(['REMOTE_ADDR' => '203.0.113.5'])
        ->postJson("http://{$tenant->subdomain}.ethr.test/api/v1/devices/webhook/zkteco", $payload)
        ->assertOk()
        ->assertJsonPath('status', 'processed');

    $this->assertDatabaseHas('attendance_records', [
        'employee_id' => $employee->id,
        'source' => 'biometric',
    ]);
});

test('zkteco webhook rejects a token-less device from a non-allowlisted IP', function () {
    $tenant = createTenant();
    $branch = Branch::factory()->create(['tenant_id' => $tenant->id]);
    Device::factory()->zkteco()->create([
        'tenant_id' => $tenant->id,
        'branch_id' => $branch->id,
        'serial_number' => 'ZK-LEGACY-2',
        'webhook_token' => null,
        'webhook_ip_allowlist' => ['203.0.113.5'],
    ]);
    Employee::factory()->create(['tenant_id' => $tenant->id, 'employee_code' => 'EMP-LEGACY-2']);

    test()->withServerVariables(['REMOTE_ADDR' => '198.51.100.9'])
        ->postJson("http://{$tenant->subdomain}.ethr.test/api/v1/devices/webhook/zkteco", [
            'sn' => 'ZK-LEGACY-2',
            'records' => [['pin' => 'EMP-LEGACY-2', 'timestamp' => now()->toIso8601String(), 'punch' => 0]],
        ])
        ->assertStatus(401)
        ->assertJsonPath('status', 'unauthorized');

    $this->assertDatabaseMissing('attendance_records', ['source' => 'biometric']);
});

test('zkteco webhook rejects a token-less device with no allowlist configured', function () {
    $tenant = createTenant();
    $branch = Branch::factory()->create(['tenant_id' => $tenant->id]);
    Device::factory()->zkteco()->create([
        'tenant_id' => $tenant->id,
        'branch_id' => $branch->id,
        'serial_number' => 'ZK-ORPHAN',
        'webhook_token' => null,
        'webhook_ip_allowlist' => null,
    ]);
    Employee::factory()->create(['tenant_id' => $tenant->id, 'employee_code' => 'EMP-ORPHAN']);

    // Fail-closed: no token, no allowlist → unreachable.
    test()->postJson("http://{$tenant->subdomain}.ethr.test/api/v1/devices/webhook/zkteco", [
        'sn' => 'ZK-ORPHAN',
        'records' => [['pin' => 'EMP-ORPHAN', 'timestamp' => now()->toIso8601String(), 'punch' => 0]],
    ])->assertStatus(401);

    $this->assertDatabaseMissing('attendance_records', ['source' => 'biometric']);
});

test('zkteco webhook processes event for known employee', function () {
    $tenant = createTenant();
    $user = actingAsUser(['role' => UserRole::TENANT_ADMIN], $tenant);

    $branch = Branch::factory()->create(['tenant_id' => $tenant->id]);
    $device = Device::factory()->zkteco()->create([
        'tenant_id' => $tenant->id,
        'branch_id' => $branch->id,
        'serial_number' => 'ZK-SN-001',
        'webhook_token' => 'zk-secret-token',
    ]);
    $employee = Employee::factory()->create([
        'tenant_id' => $tenant->id,
        'employee_code' => 'EMP-ZK001',
    ]);

    $response = test()->withHeader('X-Webhook-Token', 'zk-secret-token')
        ->postJson("http://{$tenant->subdomain}.ethr.test/api/v1/devices/webhook/zkteco", [
            'sn' => 'ZK-SN-001',
            'records' => [
                [
                    'pin' => 'EMP-ZK001',
                    'timestamp' => now()->toIso8601String(),
                    'punch' => 0,
                ],
            ],
        ]);

    $response->assertOk()
        ->assertJsonPath('status', 'processed')
        ->assertJsonPath('count', 1);

    $this->assertDatabaseHas('attendance_records', [
        'employee_id' => $employee->id,
        'source' => 'biometric',
    ]);
});

// A webhook is delayed ingestion: a device that was offline delivers its
// buffer later, so the record must be dated by the event's own time, not by
// when it reached the server (AttendanceInput::$occurredAt says so). Hikvision
// and ZKTeco passed it; Suprema parsed `datetime`, used it in the idempotency
// key, and then dropped it, so every Suprema punch was dated "now".
test('every vendor webhook dates the record by the event time, not arrival', function (string $adapter, string $path, Closure $payload) {
    $tenant = createTenant();
    $branch = Branch::factory()->create(['tenant_id' => $tenant->id]);
    Device::factory()->create([
        'tenant_id' => $tenant->id,
        'branch_id' => $branch->id,
        'adapter_type' => $adapter,
        'serial_number' => strtoupper($adapter).'-OCCURRED',
        'webhook_token' => "{$adapter}-occurred-token",
    ]);
    $employee = Employee::factory()->create([
        'tenant_id' => $tenant->id,
        'employee_code' => 'EMP-OCCURRED',
    ]);

    // Stored cut to the minute (AR-CLOCK-06, ruled 2026-12-01), so the event time is a whole minute.
    $eventAt = now()->subHours(3)->startOfMinute();

    test()->withHeader('X-Webhook-Token', "{$adapter}-occurred-token")
        ->postJson("http://{$tenant->subdomain}.ethr.test/api/v1/devices/webhook/{$path}", $payload($eventAt->toIso8601String()))
        ->assertOk()
        ->assertJsonPath('status', $adapter === 'hikvision' ? 'accepted' : 'processed');

    $record = AttendanceRecord::withoutGlobalScopes()->where('employee_id', $employee->id)->sole();

    expect($record->check_in->equalTo($eventAt))->toBeTrue(
        "check_in was {$record->check_in->toIso8601String()}, the event happened at {$eventAt->toIso8601String()}"
    );
})->with([
    'hikvision' => ['hikvision', 'hikvision', fn (string $at) => [
        'AccessControllerEvent' => ['employeeNoString' => 'EMP-OCCURRED', 'time' => $at],
    ]],
    'zkteco' => ['zkteco', 'zkteco', fn (string $at) => [
        'records' => [['pin' => 'EMP-OCCURRED', 'timestamp' => $at, 'punch' => 0]],
    ]],
    'suprema' => ['suprema', 'suprema', fn (string $at) => [
        'events' => [['user_id' => 'EMP-OCCURRED', 'datetime' => $at, 'event_type_id' => 0x1000]],
    ]],
]);

// ── Device Audit Logging ──

test('device creation is audit logged', function () {
    $tenant = createTenant();
    $user = actingAsUser(['role' => UserRole::TENANT_ADMIN], $tenant);
    $branch = Branch::factory()->create(['tenant_id' => $tenant->id]);

    test()->postJson("http://{$tenant->subdomain}.ethr.test/api/v1/devices", [
        'name' => 'Audit Test Device',
        'adapter_type' => 'hikvision',
        'branch_public_id' => $branch->public_id,
        'connection_config' => ['ip' => '1.2.3.4', 'port' => 80],
    ])->assertStatus(201);

    $this->assertDatabaseHas('audit_log', [
        'action' => 'device.created',
    ]);
});

// ── Tenant Isolation ──

test('devices are isolated per tenant', function () {
    $tenant1 = createTenant(['subdomain' => 'alpha']);
    $tenant2 = createTenant(['subdomain' => 'beta']);

    $branch1 = Branch::factory()->create(['tenant_id' => $tenant1->id]);
    $branch2 = Branch::factory()->create(['tenant_id' => $tenant2->id]);

    Device::factory()->count(2)->create(['tenant_id' => $tenant1->id, 'branch_id' => $branch1->id]);
    Device::factory()->count(3)->create(['tenant_id' => $tenant2->id, 'branch_id' => $branch2->id]);

    $user1 = actingAsUser(['role' => UserRole::HR_ADMIN], $tenant1);

    $response = test()->getJson('http://alpha.ethr.test/api/v1/devices');

    $response->assertOk()
        ->assertJsonCount(2, 'data');
});

// ── Device Events ──

test('device events endpoint returns employee name and code', function () {
    $tenant = createTenant();
    actingAsUser(['role' => UserRole::TENANT_ADMIN], $tenant);

    $branch = Branch::factory()->create(['tenant_id' => $tenant->id]);
    $device = Device::factory()->create(['tenant_id' => $tenant->id, 'branch_id' => $branch->id]);
    $employee = Employee::factory()->create([
        'tenant_id' => $tenant->id,
        'name' => 'Abebe Kebede',
        'employee_code' => 'EMP-0007',
    ]);

    AttendanceRecord::factory()->create([
        'tenant_id' => $tenant->id,
        'employee_id' => $employee->id,
        'device_id' => $device->id,
    ]);

    // Regression: this endpoint eager-loaded non-existent `first_name`/`last_name`
    // columns on employees and returned 500 for every device-events request.
    $response = test()->getJson("http://{$tenant->subdomain}.ethr.test/api/v1/devices/{$device->public_id}/events");

    $response->assertOk();
    expect($response->json('data.0.employee_name'))->toBe('Abebe Kebede');
    expect($response->json('data.0.employee_code'))->toBe('EMP-0007');
});

test('employee cannot view device events', function () {
    $tenant = createTenant();
    $employee = Employee::factory()->create(['tenant_id' => $tenant->id]);
    $user = createUser(['role' => UserRole::EMPLOYEE, 'employee_id' => $employee->id], $tenant);
    test()->actingAs($user);

    $branch = Branch::factory()->create(['tenant_id' => $tenant->id]);
    $device = Device::factory()->create(['tenant_id' => $tenant->id, 'branch_id' => $branch->id]);

    test()->getJson("http://{$tenant->subdomain}.ethr.test/api/v1/devices/{$device->public_id}/events")
        ->assertForbidden();
});

test('device status probe fails fast and gracefully for an unreachable device', function () {
    $tenant = createTenant();
    actingAsUser(['role' => UserRole::TENANT_ADMIN], $tenant);
    $branch = Branch::factory()->create(['tenant_id' => $tenant->id]);

    // TEST-NET-1 (RFC 5737) — guaranteed unreachable. The adapter's connectTimeout must
    // bound the live probe so an offline device cannot block a worker for ~20s.
    $device = Device::factory()->create([
        'tenant_id' => $tenant->id,
        'branch_id' => $branch->id,
        'adapter_type' => 'hikvision',
        'connection_config' => ['ip' => '192.0.2.1', 'port' => 80, 'username' => 'admin', 'password' => 'x'],
    ]);

    test()->getJson("http://{$tenant->subdomain}.ethr.test/api/v1/devices/{$device->public_id}/status")
        ->assertOk()
        ->assertJsonPath('status', 'offline');

    // Time the adapter probe itself rather than the whole HTTP request: routing,
    // migrations and DB work are subject to scheduler contention under a parallel
    // run, which is unrelated to the connect-timeout budget being asserted here.
    $start = microtime(true);
    app(DeviceManager::class)->adapter($device)->getStatus($device);
    $elapsed = microtime(true) - $start;

    expect($elapsed)->toBeLessThan(12.0);
});

// ── Authentication ──

test('devices require authentication', function () {
    $tenant = createTenant(['subdomain' => 'authtest']);

    test()->getJson('http://authtest.ethr.test/api/v1/devices')
        ->assertUnauthorized();
});
