<?php

declare(strict_types=1);

use App\Enums\UserRole;
use App\Models\AttendanceRecord;
use App\Models\Employee;
use App\Services\FileStorageService;
use App\Support\PhotoConsent;
use Illuminate\Support\Facades\Storage;

test('mobile check-in stores the selfie and records its object key', function () {
    Storage::fake('local');

    $tenant = createTenant();
    $employee = Employee::factory()->create(['tenant_id' => $tenant->id]);
    $user = createUser(['role' => UserRole::EMPLOYEE, 'employee_id' => $employee->id], $tenant);
    // The selfie is taken with the employee's consent (Proclamation 1321/2024).
    PhotoConsent::give($user);
    test()->actingAs($user);

    $response = test()->postJson("http://{$tenant->subdomain}.ethr.test/api/v1/attendance/mobile/check-in", [
        'idempotency_key' => (string) Str::uuid(),
        'latitude' => 9.0192,
        'longitude' => 38.7525,
        'photo' => selfieDataUrl(),
    ]);

    $response->assertStatus(201);

    $record = AttendanceRecord::query()->where('employee_id', $employee->id)->firstOrFail();

    expect($record->photo_path)->toBeString()
        ->and($record->photo_path)->toContain('/selfies/')
        ->and($record->photo_path)->not->toStartWith('data:');

    Storage::disk('local')->assertExists($record->photo_path);
});

test('a check-out selfie is kept without overwriting the check-in one', function () {
    Storage::fake('local');

    $tenant = createTenant();
    $employee = Employee::factory()->create(['tenant_id' => $tenant->id]);
    $user = createUser(['role' => UserRole::EMPLOYEE, 'employee_id' => $employee->id], $tenant);
    // The selfie is taken with the employee's consent (Proclamation 1321/2024).
    PhotoConsent::give($user);
    test()->actingAs($user);

    test()->postJson("http://{$tenant->subdomain}.ethr.test/api/v1/attendance/mobile/check-in", [
        'idempotency_key' => (string) Str::uuid(),
        'latitude' => 9.0192,
        'longitude' => 38.7525,
        'photo' => selfieDataUrl(),
    ])->assertStatus(201);

    $checkInPhoto = AttendanceRecord::query()
        ->where('employee_id', $employee->id)
        ->value('photo_path');

    // A check-out in the check-in's minute is a double tap (AR-DAY-16), so the departure comes later.
    test()->travel(2)->minutes();

    test()->postJson("http://{$tenant->subdomain}.ethr.test/api/v1/attendance/mobile/check-out", [
        'idempotency_key' => (string) Str::uuid(),
        'latitude' => 9.0192,
        'longitude' => 38.7525,
        'photo' => selfieDataUrl(),
    ])->assertStatus(200);

    $record = AttendanceRecord::query()->where('employee_id', $employee->id)->firstOrFail();
    $checkOutPhoto = $record->metadata['checkout_photo_path'] ?? null;

    expect($record->photo_path)->toBe($checkInPhoto)
        ->and($checkOutPhoto)->toBeString()
        ->and($checkOutPhoto)->not->toBe($checkInPhoto);

    Storage::disk('local')->assertExists($checkInPhoto);
    Storage::disk('local')->assertExists($checkOutPhoto);
});

test('mobile check-in rejects a non-image payload', function () {
    Storage::fake('local');

    $tenant = createTenant();
    $employee = Employee::factory()->create(['tenant_id' => $tenant->id]);
    $user = createUser(['role' => UserRole::EMPLOYEE, 'employee_id' => $employee->id], $tenant);
    // The selfie is taken with the employee's consent (Proclamation 1321/2024).
    PhotoConsent::give($user);
    test()->actingAs($user);

    test()->postJson("http://{$tenant->subdomain}.ethr.test/api/v1/attendance/mobile/check-in", [
        'idempotency_key' => (string) Str::uuid(),
        'latitude' => 9.0192,
        'longitude' => 38.7525,
        'photo' => 'data:image/jpeg;base64,'.base64_encode('not really a jpeg'),
    ])->assertStatus(422)->assertJsonPath('errors.photo.0', __('validation.file_magic_bytes_invalid'));

    expect(Storage::disk('local')->allFiles())->toBeEmpty();
});

test('mobile check-in rejects an unsupported image type', function () {
    Storage::fake('local');

    $tenant = createTenant();
    $employee = Employee::factory()->create(['tenant_id' => $tenant->id]);
    $user = createUser(['role' => UserRole::EMPLOYEE, 'employee_id' => $employee->id], $tenant);
    // The selfie is taken with the employee's consent (Proclamation 1321/2024).
    PhotoConsent::give($user);
    test()->actingAs($user);

    test()->postJson("http://{$tenant->subdomain}.ethr.test/api/v1/attendance/mobile/check-in", [
        'idempotency_key' => (string) Str::uuid(),
        'latitude' => 9.0192,
        'longitude' => 38.7525,
        'photo' => 'data:image/svg+xml;base64,'.base64_encode('<svg onload="alert(1)"/>'),
    ])->assertStatus(422)->assertJsonPath('errors.photo.0', __('validation.base64_image_unsupported_type'));
});

test('stored selfies are compressed within the mobile byte budget', function () {
    Storage::fake('local');

    $tenant = createTenant();
    actingAsUser(['role' => UserRole::TENANT_ADMIN], $tenant);

    $stored = app(FileStorageService::class)
        ->uploadDataUrlImage(selfieDataUrl(1600, 1600), 'selfies');

    expect($stored['size'])->toBeLessThanOrEqual(FileStorageService::SELFIE_MAX_BYTES)
        ->and($stored['mime_type'])->toBe('image/jpeg');

    $image = imagecreatefromstring(Storage::disk('local')->get($stored['path']));

    expect(max(imagesx($image), imagesy($image)))
        ->toBeLessThanOrEqual(FileStorageService::SELFIE_MAX_DIMENSION);
});
