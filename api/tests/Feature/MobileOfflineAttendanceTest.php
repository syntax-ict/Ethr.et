<?php

declare(strict_types=1);

use App\Enums\AttendanceSource;
use App\Enums\AttendanceStatus;
use App\Enums\EmployeeStatus;
use App\Enums\UserRole;
use App\Models\AttendanceRecord;
use App\Models\AttendanceSetting;
use App\Models\Branch;
use App\Models\Employee;
use App\Services\Attendance\ConflictResolver;
use App\Services\Attendance\QrCodeService;
use App\Support\PhotoConsent;
use Carbon\Carbon;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;

// ── Mobile Check-in ──

test('employee can check in via mobile with GPS', function () {
    $tenant = createTenant();
    $employee = Employee::factory()->create(['tenant_id' => $tenant->id]);
    $user = createUser(['role' => UserRole::EMPLOYEE, 'employee_id' => $employee->id], $tenant);
    test()->actingAs($user);

    $response = test()->postJson("http://{$tenant->subdomain}.ethr.test/api/v1/attendance/mobile/check-in", [
        'idempotency_key' => 'mob-ci-001',
        'latitude' => 9.0192,
        'longitude' => 38.7525,
    ]);

    $response->assertStatus(201)
        ->assertJsonPath('source', 'mobile')
        ->assertJsonMissingPath('id');
});

test('mobile check-in requires GPS coordinates', function () {
    $tenant = createTenant();
    $employee = Employee::factory()->create(['tenant_id' => $tenant->id]);
    $user = createUser(['role' => UserRole::EMPLOYEE, 'employee_id' => $employee->id], $tenant);
    test()->actingAs($user);

    test()->postJson("http://{$tenant->subdomain}.ethr.test/api/v1/attendance/mobile/check-in", [
        'idempotency_key' => 'mob-ci-002',
    ])->assertStatus(422)
        ->assertJsonValidationErrors(['latitude', 'longitude']);
});

test('mobile check-in with geofence verified has confidence 90', function () {
    $tenant = createTenant();
    $branch = Branch::factory()->create([
        'tenant_id' => $tenant->id,
        'latitude' => 9.0192,
        'longitude' => 38.7525,
        'geofence_radius_meters' => 500,
    ]);
    $employee = Employee::factory()->create([
        'tenant_id' => $tenant->id,
        'branch_id' => $branch->id,
    ]);
    $user = createUser(['role' => UserRole::EMPLOYEE, 'employee_id' => $employee->id], $tenant);
    test()->actingAs($user);

    $response = test()->postJson("http://{$tenant->subdomain}.ethr.test/api/v1/attendance/mobile/check-in", [
        'idempotency_key' => 'mob-geo-001',
        'latitude' => 9.0192,
        'longitude' => 38.7525,
    ]);

    $response->assertStatus(201)
        ->assertJsonPath('confidence_score', 90)
        ->assertJsonPath('geofence_verified', true);
});

test('mobile check-in outside geofence has confidence 88', function () {
    $tenant = createTenant();
    $branch = Branch::factory()->create([
        'tenant_id' => $tenant->id,
        'latitude' => 9.0192,
        'longitude' => 38.7525,
        'geofence_radius_meters' => 100,
    ]);
    $employee = Employee::factory()->create([
        'tenant_id' => $tenant->id,
        'branch_id' => $branch->id,
    ]);
    $user = createUser(['role' => UserRole::EMPLOYEE, 'employee_id' => $employee->id], $tenant);
    test()->actingAs($user);

    $response = test()->postJson("http://{$tenant->subdomain}.ethr.test/api/v1/attendance/mobile/check-in", [
        'idempotency_key' => 'mob-nogeo-001',
        'latitude' => 10.0,
        'longitude' => 39.0,
    ]);

    $response->assertStatus(201)
        ->assertJsonPath('confidence_score', 88)
        ->assertJsonPath('geofence_verified', false);
});

test('mobile check-in with selfie has confidence 95', function () {
    Storage::fake('local');

    $tenant = createTenant();
    $employee = Employee::factory()->create(['tenant_id' => $tenant->id]);
    $user = createUser(['role' => UserRole::EMPLOYEE, 'employee_id' => $employee->id], $tenant);
    // The selfie is taken with the employee's consent (Proclamation 1321/2024).
    PhotoConsent::give($user);
    test()->actingAs($user);

    // Clients send the captured selfie inline; the server stores it and derives
    // the object key. See MobileSelfieUploadTest for the storage guarantees.
    $response = test()->postJson("http://{$tenant->subdomain}.ethr.test/api/v1/attendance/mobile/check-in", [
        'idempotency_key' => 'mob-selfie-001',
        'latitude' => 9.0,
        'longitude' => 38.0,
        'photo' => selfieDataUrl(120, 120),
    ]);

    $response->assertStatus(201)
        ->assertJsonPath('confidence_score', 95);
});

test('employee can check out via mobile', function () {
    $tenant = createTenant();
    $employee = Employee::factory()->create(['tenant_id' => $tenant->id]);
    $user = createUser(['role' => UserRole::EMPLOYEE, 'employee_id' => $employee->id], $tenant);
    test()->actingAs($user);

    AttendanceRecord::factory()->checkInOnly()->create([
        'tenant_id' => $tenant->id,
        'employee_id' => $employee->id,
        'date' => now()->format('Y-m-d'),
        'check_in' => now()->subHours(4),
        'source' => AttendanceSource::MOBILE,
    ]);

    $response = test()->postJson("http://{$tenant->subdomain}.ethr.test/api/v1/attendance/mobile/check-out", [
        'idempotency_key' => 'mob-co-001',
    ]);

    $response->assertOk();
});

// ── QR Attendance ──

test('hr admin can generate QR code', function () {
    $tenant = createTenant();
    $user = actingAsUser(['role' => UserRole::HR_ADMIN], $tenant);
    $branch = Branch::factory()->create(['tenant_id' => $tenant->id]);

    $response = test()->getJson("http://{$tenant->subdomain}.ethr.test/api/v1/attendance/qr/generate?branch_public_id={$branch->public_id}");

    $response->assertOk()
        ->assertJsonStructure(['token', 'branch_public_id', 'expires_at']);
});

test('employee can check in via QR code', function () {
    $tenant = createTenant();
    $branch = Branch::factory()->create(['tenant_id' => $tenant->id]);

    $qrService = app(QrCodeService::class);
    $qrData = $qrService->generate($branch, null, 30);

    $employee = Employee::factory()->create(['tenant_id' => $tenant->id]);
    $user = createUser(['role' => UserRole::EMPLOYEE, 'employee_id' => $employee->id], $tenant);
    test()->actingAs($user);

    $response = test()->postJson("http://{$tenant->subdomain}.ethr.test/api/v1/attendance/qr", [
        'idempotency_key' => 'qr-ci-001',
        'qr_token' => $qrData['token'],
        'type' => 'check_in',
    ]);

    $response->assertStatus(201)
        ->assertJsonPath('source', 'qr')
        ->assertJsonPath('confidence_score', 85);
});

test('expired QR code is rejected', function () {
    $tenant = createTenant();
    $branch = Branch::factory()->create(['tenant_id' => $tenant->id]);

    Carbon::setTestNow(now()->subHours(2));
    $qrService = app(QrCodeService::class);
    $qrData = $qrService->generate($branch, null, 30);
    Carbon::setTestNow();

    $employee = Employee::factory()->create(['tenant_id' => $tenant->id]);
    $user = createUser(['role' => UserRole::EMPLOYEE, 'employee_id' => $employee->id], $tenant);
    test()->actingAs($user);

    test()->postJson("http://{$tenant->subdomain}.ethr.test/api/v1/attendance/qr", [
        'idempotency_key' => 'qr-exp-001',
        'qr_token' => $qrData['token'],
        'type' => 'check_in',
    ])->assertStatus(422);
});

test('invalid QR token is rejected', function () {
    $tenant = createTenant();
    $employee = Employee::factory()->create(['tenant_id' => $tenant->id]);
    $user = createUser(['role' => UserRole::EMPLOYEE, 'employee_id' => $employee->id], $tenant);
    test()->actingAs($user);

    test()->postJson("http://{$tenant->subdomain}.ethr.test/api/v1/attendance/qr", [
        'idempotency_key' => 'qr-invalid-001',
        'qr_token' => 'totally-fake-token',
        'type' => 'check_in',
    ])->assertStatus(422);
});

test('QR code from different tenant is rejected', function () {
    $tenant1 = createTenant(['subdomain' => 'alpha']);
    $tenant2 = createTenant(['subdomain' => 'beta']);

    $branch2 = Branch::factory()->create(['tenant_id' => $tenant2->id]);
    $qrService = app(QrCodeService::class);
    $qrData = $qrService->generate($branch2, null, 30);

    $employee = Employee::factory()->create(['tenant_id' => $tenant1->id]);
    $user = createUser(['role' => UserRole::EMPLOYEE, 'employee_id' => $employee->id], $tenant1);
    test()->actingAs($user);

    test()->postJson('http://alpha.ethr.test/api/v1/attendance/qr', [
        'idempotency_key' => 'qr-cross-001',
        'qr_token' => $qrData['token'],
        'type' => 'check_in',
    ])->assertStatus(422);
});

// ── QR Code Service ──

test('qr code service generates and validates token', function () {
    $tenant = createTenant();
    $branch = Branch::factory()->create(['tenant_id' => $tenant->id]);

    $service = new QrCodeService;
    $result = $service->generate($branch, null, 30);

    expect($result)->toHaveKeys(['token', 'branch_public_id', 'expires_at']);

    $payload = $service->validate($result['token'], $tenant->id);
    expect($payload)->not->toBeNull();
    expect($payload['branch_id'])->toBe($branch->id);
});

test('qr code service rejects expired token', function () {
    $tenant = createTenant();
    $branch = Branch::factory()->create(['tenant_id' => $tenant->id]);

    Carbon::setTestNow(now()->subHours(2));
    $service = new QrCodeService;
    $result = $service->generate($branch, null, 30);
    Carbon::setTestNow();

    $payload = $service->validate($result['token'], $tenant->id);
    expect($payload)->toBeNull();
});

// ── Offline Batch Sync ──

test('employee can sync offline attendance records', function () {
    $tenant = createTenant();
    $employee = Employee::factory()->create(['tenant_id' => $tenant->id]);
    $user = createUser(['role' => UserRole::EMPLOYEE, 'employee_id' => $employee->id], $tenant);
    test()->actingAs($user);

    $response = test()->postJson("http://{$tenant->subdomain}.ethr.test/api/v1/attendance/sync", [
        'records' => [
            [
                'idempotency_key' => 'offline-001',
                'employee_public_id' => $employee->public_id,
                'type' => 'check_in',
                'timestamp' => now()->subHours(4)->toIso8601String(),
                'latitude' => 9.0,
                'longitude' => 38.0,
                'offline_token' => hash('sha256', 'offline-001'),
            ],
            [
                'idempotency_key' => 'offline-002',
                'employee_public_id' => $employee->public_id,
                // The day's one record is opened by the first punch; a second
                // check-in while it is open is already on record (PunchOutcome).
                'type' => 'check_out',
                'timestamp' => now()->subHours(2)->toIso8601String(),
                'latitude' => 9.0,
                'longitude' => 38.0,
                'offline_token' => hash('sha256', 'offline-002'),
            ],
        ],
    ]);

    $response->assertOk()
        ->assertJsonPath('summary.created', 2)
        ->assertJsonPath('summary.duplicate', 0)
        ->assertJsonPath('summary.total', 2);
});

test('offline sync is idempotent', function () {
    $tenant = createTenant();
    $employee = Employee::factory()->create(['tenant_id' => $tenant->id]);
    $user = createUser(['role' => UserRole::EMPLOYEE, 'employee_id' => $employee->id], $tenant);
    test()->actingAs($user);

    $payload = [
        'records' => [
            [
                'idempotency_key' => 'offline-dup-001',
                'employee_public_id' => $employee->public_id,
                'type' => 'check_in',
                'timestamp' => now()->toIso8601String(),
                'offline_token' => hash('sha256', 'offline-dup-001'),
            ],
        ],
    ];

    test()->postJson("http://{$tenant->subdomain}.ethr.test/api/v1/attendance/sync", $payload)
        ->assertOk()
        ->assertJsonPath('summary.created', 1);

    test()->postJson("http://{$tenant->subdomain}.ethr.test/api/v1/attendance/sync", $payload)
        ->assertOk()
        ->assertJsonPath('summary.duplicate', 1)
        ->assertJsonPath('summary.created', 0);
});

test('offline sync reports errors for unknown employees', function () {
    $tenant = createTenant();
    $employee = Employee::factory()->create(['tenant_id' => $tenant->id]);
    $user = createUser(['role' => UserRole::EMPLOYEE, 'employee_id' => $employee->id], $tenant);
    test()->actingAs($user);

    $response = test()->postJson("http://{$tenant->subdomain}.ethr.test/api/v1/attendance/sync", [
        'records' => [
            [
                'idempotency_key' => 'offline-err-001',
                'employee_public_id' => 'nonexistent-public-id',
                'type' => 'check_in',
                'timestamp' => now()->toIso8601String(),
                'offline_token' => hash('sha256', 'test'),
            ],
        ],
    ]);

    $response->assertOk()
        ->assertJsonPath('summary.error', 1)
        ->assertJsonPath('summary.created', 0);
});

// ── N50: offline sync is the caller's own, inside a time window ──

test('an employee cannot sync punches for a colleague', function () {
    // Every role holds attendance.checkIn, and the route recorded any employee
    // in the tenant: the gap N15 closed for the kiosk route, on another route.
    $tenant = createTenant();
    $employee = Employee::factory()->create(['tenant_id' => $tenant->id]);
    $colleague = Employee::factory()->create(['tenant_id' => $tenant->id]);
    test()->actingAs(createUser(['role' => UserRole::EMPLOYEE, 'employee_id' => $employee->id], $tenant));

    test()->postJson("http://{$tenant->subdomain}.ethr.test/api/v1/attendance/sync", [
        'records' => [[
            'idempotency_key' => 'off-colleague',
            'employee_public_id' => $colleague->public_id,
            'type' => 'check_in',
            'timestamp' => now()->subHour()->toIso8601String(),
            'offline_token' => 'tok-colleague',
        ]],
    ])->assertOk()
        ->assertJsonPath('summary.error', 1)
        ->assertJsonPath('results.0.detail', __('attendance.offline_not_own'));

    expect(AttendanceRecord::where('employee_id', $colleague->id)->exists())->toBeFalse();
});

test('someone who manages attendance can still sync for others', function () {
    $tenant = createTenant();
    $colleague = Employee::factory()->create(['tenant_id' => $tenant->id]);
    test()->actingAs(createUser(['role' => UserRole::HR_ADMIN], $tenant));

    test()->postJson("http://{$tenant->subdomain}.ethr.test/api/v1/attendance/sync", [
        'records' => [[
            'idempotency_key' => 'off-hr',
            'employee_public_id' => $colleague->public_id,
            'type' => 'check_in',
            'timestamp' => now()->subHour()->toIso8601String(),
            'offline_token' => 'tok-hr',
        ]],
    ])->assertOk()->assertJsonPath('summary.created', 1);
});

test('a punch outside the offline window is refused without losing the rest of the batch', function () {
    // The device clock decided the punch time outright: months back, or ahead.
    $tenant = createTenant();
    $employee = Employee::factory()->create(['tenant_id' => $tenant->id]);
    test()->actingAs(createUser(['role' => UserRole::EMPLOYEE, 'employee_id' => $employee->id], $tenant));

    $record = fn (string $key, string $at): array => [
        'idempotency_key' => $key,
        'employee_public_id' => $employee->public_id,
        'type' => 'check_in',
        'timestamp' => $at,
        'offline_token' => "tok-{$key}",
    ];

    test()->postJson("http://{$tenant->subdomain}.ethr.test/api/v1/attendance/sync", [
        'records' => [
            $record('too-old', now()->subDays(8)->toIso8601String()),
            $record('future', now()->addHour()->toIso8601String()),
            $record('in-window', now()->subDays(6)->toIso8601String()),
        ],
    ])->assertOk()
        ->assertJsonPath('summary.error', 2)
        ->assertJsonPath('summary.created', 1)
        ->assertJsonPath('results.2.status', 'created');
});

// ── Every error result says whether the refusal is final ──

function syncOfflineOne(object $tenant, array $record): TestResponse
{
    return test()->postJson("http://{$tenant->subdomain}.ethr.test/api/v1/attendance/sync", ['records' => [$record]]);
}

test('a punch outside the window is a final refusal', function () {
    $tenant = createTenant();
    $employee = Employee::factory()->create(['tenant_id' => $tenant->id]);
    test()->actingAs(createUser(['role' => UserRole::EMPLOYEE, 'employee_id' => $employee->id], $tenant));

    syncOfflineOne($tenant, [
        'idempotency_key' => 'final-old', 'employee_public_id' => $employee->public_id, 'type' => 'check_in',
        'timestamp' => now()->subDays(30)->toIso8601String(), 'offline_token' => 'tok-final-old',
    ])->assertOk()
        ->assertJsonPath('results.0.status', 'error')
        ->assertJsonPath('results.0.final', true);
});

test('a colleague punch left on this phone is not final, until it is too old to ever be accepted', function () {
    $tenant = createTenant();
    $employee = Employee::factory()->create(['tenant_id' => $tenant->id]);
    $colleague = Employee::factory()->create(['tenant_id' => $tenant->id]);
    test()->actingAs(createUser(['role' => UserRole::EMPLOYEE, 'employee_id' => $employee->id], $tenant));

    $record = fn (string $key, string $at): array => [
        'idempotency_key' => $key, 'employee_public_id' => $colleague->public_id, 'type' => 'check_in',
        'timestamp' => $at, 'offline_token' => "tok-{$key}",
    ];

    // It waits for its owner...
    syncOfflineOne($tenant, $record('not-own-fresh', now()->subHour()->toIso8601String()))->assertOk()
        ->assertJsonPath('results.0.detail', __('attendance.offline_not_own'))
        ->assertJsonPath('results.0.final', false);

    // ...but a stale one answers the window first, so it ends instead of being re-sent for ever.
    syncOfflineOne($tenant, $record('not-own-stale', now()->subDays(30)->toIso8601String()))->assertOk()
        ->assertJsonPath('results.0.detail', __('attendance.offline_outside_window', ['days' => (int) config('attendance.offline_max_age_days')]))
        ->assertJsonPath('results.0.final', true);
});

test('an employee who cannot be found is not final', function () {
    $tenant = createTenant();
    $employee = Employee::factory()->create(['tenant_id' => $tenant->id]);
    test()->actingAs(createUser(['role' => UserRole::HR_ADMIN], $tenant));

    syncOfflineOne($tenant, [
        'idempotency_key' => 'final-missing', 'employee_public_id' => 'nobody-by-that-id', 'type' => 'check_in',
        'timestamp' => now()->subHour()->toIso8601String(), 'offline_token' => 'tok-final-missing',
    ])->assertOk()
        ->assertJsonPath('results.0.detail', 'Employee not found')
        ->assertJsonPath('results.0.final', false);
});

test('a check-out with no check-in yet is not final: its check-in may still be on its way', function () {
    $tenant = createTenant();
    $employee = Employee::factory()->create(['tenant_id' => $tenant->id]);
    test()->actingAs(createUser(['role' => UserRole::EMPLOYEE, 'employee_id' => $employee->id], $tenant));

    syncOfflineOne($tenant, [
        'idempotency_key' => 'final-no-open', 'employee_public_id' => $employee->public_id, 'type' => 'check_out',
        'timestamp' => now()->subHour()->toIso8601String(), 'offline_token' => 'tok-final-no-open',
    ])->assertOk()
        ->assertJsonPath('results.0.status', 'error')
        ->assertJsonPath('results.0.detail', __('attendance.no_open_check_in'))
        ->assertJsonPath('results.0.final', false);
});

test('a refusal that depends on settings read at sync time is not final', function () {
    $tenant = createTenant();
    $employee = Employee::factory()->create(['tenant_id' => $tenant->id]);
    test()->actingAs(createUser(['role' => UserRole::EMPLOYEE, 'employee_id' => $employee->id], $tenant));
    AttendanceSetting::where('tenant_id', $tenant->id)->delete();
    AttendanceSetting::create([...AttendanceSetting::defaults(), 'tenant_id' => $tenant->id, 'device_binding' => 'enforce']);

    // Phone binding is enforced and this punch carries no signature. HR can
    // exempt the person or approve a phone before the window ends.
    syncOfflineOne($tenant, [
        'idempotency_key' => 'final-binding', 'employee_public_id' => $employee->public_id, 'type' => 'check_in',
        'timestamp' => now()->subHour()->toIso8601String(), 'offline_token' => 'tok-final-binding',
    ])->assertOk()
        ->assertJsonPath('results.0.status', 'error')
        ->assertJsonPath('results.0.code', fn ($code) => is_string($code) && $code !== '')
        ->assertJsonPath('results.0.final', false);
});

test('a punch by an employee who has left is final', function () {
    $tenant = createTenant();
    $employee = Employee::factory()->create([
        'tenant_id' => $tenant->id,
        'status' => EmployeeStatus::RESIGNED,
        'termination_date' => now()->subMonths(2)->toDateString(),
    ]);
    // A departed employee's own session is refused before it reaches sync, so
    // this is the path that remains: someone who may record for others sends
    // a punch the phone kept for them.
    test()->actingAs(createUser(['role' => UserRole::HR_ADMIN], $tenant));

    syncOfflineOne($tenant, [
        'idempotency_key' => 'final-left', 'employee_public_id' => $employee->public_id, 'type' => 'check_in',
        'timestamp' => now()->subHour()->toIso8601String(), 'offline_token' => 'tok-final-left',
    ])->assertOk()
        ->assertJsonPath('results.0.status', 'error')
        ->assertJsonPath('results.0.detail', __('attendance.employee_has_left'))
        ->assertJsonPath('results.0.final', true);
});

test('an unexpected failure is not final, and does not carry its own text', function () {
    $tenant = createTenant();
    $employee = Employee::factory()->create(['tenant_id' => $tenant->id]);
    test()->actingAs(createUser(['role' => UserRole::EMPLOYEE, 'employee_id' => $employee->id], $tenant));
    // The engine is final, so the failure comes from underneath it: a write that throws.
    Event::listen('eloquent.creating: '.AttendanceRecord::class, fn () => throw new RuntimeException('database went away'));

    syncOfflineOne($tenant, [
        'idempotency_key' => 'final-boom', 'employee_public_id' => $employee->public_id, 'type' => 'check_in',
        'timestamp' => now()->subHour()->toIso8601String(), 'offline_token' => 'tok-final-boom',
    ])->assertOk()
        ->assertJsonPath('results.0.status', 'error')
        ->assertJsonPath('results.0.detail', __('attendance.punch_failed'))
        ->assertJsonPath('results.0.final', false);
});

test('a punch that is recorded carries no final key', function () {
    $tenant = createTenant();
    $employee = Employee::factory()->create(['tenant_id' => $tenant->id]);
    test()->actingAs(createUser(['role' => UserRole::EMPLOYEE, 'employee_id' => $employee->id], $tenant));

    syncOfflineOne($tenant, [
        'idempotency_key' => 'final-ok', 'employee_public_id' => $employee->public_id, 'type' => 'check_in',
        'timestamp' => now()->subHour()->toIso8601String(), 'offline_token' => 'tok-final-ok',
    ])->assertOk()
        ->assertJsonPath('results.0.status', 'created')
        ->assertJsonMissingPath('results.0.final');
});

test('offline sync has confidence score 88', function () {
    $tenant = createTenant();
    $employee = Employee::factory()->create(['tenant_id' => $tenant->id]);
    $user = createUser(['role' => UserRole::EMPLOYEE, 'employee_id' => $employee->id], $tenant);
    test()->actingAs($user);

    test()->postJson("http://{$tenant->subdomain}.ethr.test/api/v1/attendance/sync", [
        'records' => [
            [
                'idempotency_key' => 'offline-conf-001',
                'employee_public_id' => $employee->public_id,
                'type' => 'check_in',
                'timestamp' => now()->toIso8601String(),
                'offline_token' => hash('sha256', 'conf-001'),
            ],
        ],
    ])->assertOk();

    $record = AttendanceRecord::where('employee_id', $employee->id)->first();
    expect($record->confidence_score)->toBe(88);
    expect($record->source)->toBe(AttendanceSource::OFFLINE_MOBILE);
});

// ── Conflict Resolver ──

test('conflict resolver merges same-minute records from different sources keeping higher confidence', function () {
    // Formal decision table (PHASE_03 GAP-FIX-2): different source, same minute → Merge, keep highest confidence.
    $tenant = createTenant();
    $employee = Employee::factory()->create(['tenant_id' => $tenant->id]);

    $existing = AttendanceRecord::factory()->create([
        'tenant_id' => $tenant->id,
        'employee_id' => $employee->id,
        'check_in' => Carbon::today()->setTime(8, 30),
        'confidence_score' => 75,
        'source' => AttendanceSource::WEB,
    ]);

    $newRecord = AttendanceRecord::factory()->create([
        'tenant_id' => $tenant->id,
        'employee_id' => $employee->id,
        'date' => $existing->date,
        'check_in' => Carbon::today()->setTime(8, 30),
        'confidence_score' => 100,
        'source' => AttendanceSource::BIOMETRIC,
    ]);

    $resolver = new ConflictResolver;
    $result = $resolver->resolve($newRecord);

    expect($result->action)->toBe('merged');
    expect($result->record->id)->toBe($newRecord->id);
    $existing->refresh();
    expect($existing->status)->toBe(AttendanceStatus::VOIDED);
    expect(AttendanceRecord::find($newRecord->id))->not->toBeNull();
});

test('conflict resolver dedupes same-minute records keeping the first on a confidence tie', function () {
    $tenant = createTenant();
    $employee = Employee::factory()->create(['tenant_id' => $tenant->id]);

    $existing = AttendanceRecord::factory()->create([
        'tenant_id' => $tenant->id,
        'employee_id' => $employee->id,
        'check_in' => Carbon::today()->setTime(8, 30),
        'confidence_score' => 75,
        'source' => AttendanceSource::WEB,
    ]);

    $newRecord = AttendanceRecord::factory()->create([
        'tenant_id' => $tenant->id,
        'employee_id' => $employee->id,
        'date' => $existing->date,
        'check_in' => Carbon::today()->setTime(8, 30),
        'confidence_score' => 75,
        'source' => AttendanceSource::WEB,
    ]);

    $result = (new ConflictResolver)->resolve($newRecord);

    expect($result->action)->toBe('deduped');
    expect(AttendanceRecord::find($existing->id))->not->toBeNull();
    $newRecord->refresh();
    expect($newRecord->status)->toBe(AttendanceStatus::VOIDED);
});

test('conflict resolver merges records 1-5 minutes apart into one spanning record', function () {
    $tenant = createTenant();
    $employee = Employee::factory()->create(['tenant_id' => $tenant->id]);

    $existing = AttendanceRecord::factory()->create([
        'tenant_id' => $tenant->id,
        'employee_id' => $employee->id,
        'check_in' => Carbon::today()->setTime(8, 30),
        'check_out' => null,
        'confidence_score' => 75,
        'source' => AttendanceSource::WEB,
    ]);

    $newRecord = AttendanceRecord::factory()->create([
        'tenant_id' => $tenant->id,
        'employee_id' => $employee->id,
        'date' => $existing->date,
        'check_in' => Carbon::today()->setTime(8, 33),
        'check_out' => Carbon::today()->setTime(17, 0),
        'confidence_score' => 100,
        'source' => AttendanceSource::BIOMETRIC,
    ]);

    $result = (new ConflictResolver)->resolve($newRecord);

    expect($result->action)->toBe('merged');
    $existing->refresh();
    expect($existing->status)->toBe(AttendanceStatus::VOIDED);
    $survivor = AttendanceRecord::find($newRecord->id);
    expect($survivor)->not->toBeNull();
    expect($survivor->check_in->format('H:i'))->toBe('08:30');
    expect($survivor->check_out->format('H:i'))->toBe('17:00');
});

test('conflict resolver flags records more than 5 minutes apart for review, keeping both', function () {
    $tenant = createTenant();
    $employee = Employee::factory()->create(['tenant_id' => $tenant->id]);

    $existing = AttendanceRecord::factory()->create([
        'tenant_id' => $tenant->id,
        'employee_id' => $employee->id,
        'check_in' => Carbon::today()->setTime(8, 30),
        'confidence_score' => 75,
        'source' => AttendanceSource::WEB,
    ]);

    $newRecord = AttendanceRecord::factory()->create([
        'tenant_id' => $tenant->id,
        'employee_id' => $employee->id,
        'date' => $existing->date,
        'check_in' => Carbon::today()->setTime(8, 40),
        'confidence_score' => 100,
        'source' => AttendanceSource::BIOMETRIC,
    ]);

    $result = (new ConflictResolver)->resolve($newRecord);

    expect($result->action)->toBe('flagged');
    expect(AttendanceRecord::find($existing->id))->not->toBeNull();
    expect(AttendanceRecord::find($newRecord->id))->not->toBeNull();
    expect($result->record->metadata['conflict_with'])->toBe($existing->public_id);
});

test('conflict resolver reports no conflict for an unrelated first check-in', function () {
    $tenant = createTenant();
    $employee = Employee::factory()->create(['tenant_id' => $tenant->id]);

    $newRecord = AttendanceRecord::factory()->create([
        'tenant_id' => $tenant->id,
        'employee_id' => $employee->id,
        'check_in' => Carbon::today()->setTime(8, 30),
    ]);

    $result = (new ConflictResolver)->resolve($newRecord);

    expect($result->action)->toBe('created');
});

// ── Conflict Resolver wired into the live check-in pipeline ──

afterEach(fn () => Carbon::setTestNow());

test('a second web check-in in the same cut minute is a duplicate, answered with the one record, the resolver having run', function () {
    // Held inside one minute so a boundary cannot fall between the two taps.
    Carbon::setTestNow(now()->startOfMinute()->addSeconds(10));
    $tenant = createTenant();
    $employee = Employee::factory()->create(['tenant_id' => $tenant->id]);
    $user = createUser(['role' => UserRole::EMPLOYEE, 'employee_id' => $employee->id], $tenant);
    test()->actingAs($user);

    test()->postJson("http://{$tenant->subdomain}.ethr.test/api/v1/attendance/check-in", [
        'idempotency_key' => 'web-ci-conflict-1',
        'source' => 'web',
    ])->assertCreated();

    test()->postJson("http://{$tenant->subdomain}.ethr.test/api/v1/attendance/check-in", [
        'idempotency_key' => 'web-ci-conflict-2',
        'source' => 'web',
    ])->assertOk();

    expect(AttendanceRecord::where('employee_id', $employee->id)->where('status', '!=', 'voided')->count())->toBe(1);
    $this->assertDatabaseHas('audit_log', ['action' => 'attendance.conflict_deduped']);
});

test('a flagged conflict is visible in the attendance record API response', function () {
    $tenant = createTenant();
    $employee = Employee::factory()->create(['tenant_id' => $tenant->id]);

    $existing = AttendanceRecord::factory()->create([
        'tenant_id' => $tenant->id,
        'employee_id' => $employee->id,
        'check_in' => Carbon::today()->setTime(8, 30),
    ]);

    $newRecord = AttendanceRecord::factory()->create([
        'tenant_id' => $tenant->id,
        'employee_id' => $employee->id,
        'date' => $existing->date,
        'check_in' => Carbon::today()->setTime(8, 40),
    ]);

    (new ConflictResolver)->resolve($newRecord);

    $response = test()->actingAs(createUser(['role' => UserRole::HR_ADMIN], $tenant))
        ->getJson("http://{$tenant->subdomain}.ethr.test/api/v1/attendance");

    $response->assertOk();
    $flagged = collect($response->json('data'))->firstWhere('public_id', $newRecord->public_id);
    expect($flagged['conflict']['action'])->toBe('flagged');
    expect($flagged['conflict']['with_record_public_id'])->toBe($existing->public_id);
});

// ── Authentication ──

test('mobile check-in requires authentication', function () {
    $tenant = createTenant(['subdomain' => 'authtest']);

    test()->postJson('http://authtest.ethr.test/api/v1/attendance/mobile/check-in', [])
        ->assertUnauthorized();
});

test('QR scan requires authentication', function () {
    $tenant = createTenant(['subdomain' => 'authtest']);

    test()->postJson('http://authtest.ethr.test/api/v1/attendance/qr', [])
        ->assertUnauthorized();
});

test('offline sync requires authentication', function () {
    $tenant = createTenant(['subdomain' => 'authtest']);

    test()->postJson('http://authtest.ethr.test/api/v1/attendance/sync', [])
        ->assertUnauthorized();
});

// ── Offline sync once the organisation has attendance settings ──
//
// Production, 2026-10-12 (attendance QA A2): with a settings row — created the
// first time anyone opens the settings page — every synced record came back
// "This attendance method is not enabled", offline_sync_enabled: true or not.
// The tests above passed only because their tenants have no settings row.

function syncOneOfflinePunch($tenant, Employee $employee): TestResponse
{
    return test()->postJson("http://{$tenant->subdomain}.ethr.test/api/v1/attendance/sync", [
        'records' => [[
            'idempotency_key' => 'offline-settings-'.uniqid(),
            'employee_public_id' => $employee->public_id,
            'type' => 'check_in',
            'timestamp' => now()->subMinutes(10)->toIso8601String(),
            'offline_token' => hash('sha256', uniqid()),
        ]],
    ]);
}

test('offline sync is accepted under the default attendance settings', function () {
    $tenant = createTenant();
    AttendanceSetting::create(['tenant_id' => $tenant->id, ...AttendanceSetting::defaults()]);
    $employee = Employee::factory()->create(['tenant_id' => $tenant->id]);
    test()->actingAs(createUser(['role' => UserRole::EMPLOYEE, 'employee_id' => $employee->id], $tenant));

    syncOneOfflinePunch($tenant, $employee)
        ->assertOk()
        ->assertJsonPath('summary.created', 1)
        ->assertJsonPath('summary.error', 0);
});

test('offline sync is refused when the organisation switches it off', function () {
    $tenant = createTenant();
    AttendanceSetting::create(['tenant_id' => $tenant->id, ...AttendanceSetting::defaults(), 'offline_sync_enabled' => false]);
    $employee = Employee::factory()->create(['tenant_id' => $tenant->id]);
    test()->actingAs(createUser(['role' => UserRole::EMPLOYEE, 'employee_id' => $employee->id], $tenant));

    syncOneOfflinePunch($tenant, $employee)
        ->assertOk()
        ->assertJsonPath('summary.created', 0)
        ->assertJsonPath('summary.error', 1);
});

test('offline sync is refused when mobile punching is disabled', function () {
    $tenant = createTenant();
    AttendanceSetting::create(['tenant_id' => $tenant->id, ...AttendanceSetting::defaults(), 'enabled_methods' => ['web', 'manual']]);
    $employee = Employee::factory()->create(['tenant_id' => $tenant->id]);
    test()->actingAs(createUser(['role' => UserRole::EMPLOYEE, 'employee_id' => $employee->id], $tenant));

    syncOneOfflinePunch($tenant, $employee)
        ->assertOk()
        ->assertJsonPath('summary.created', 0)
        ->assertJsonPath('summary.error', 1);
});
