<?php

declare(strict_types=1);

use App\Enums\UserRole;
use App\Models\Announcement;
use App\Models\AttendanceRecord;
use App\Models\Employee;
use App\Models\Holiday;
use App\Models\LeaveBalance;
use App\Models\LeaveType;

// ── Employee Dashboard ──

test('employee can access dashboard', function () {
    $tenant = createTenant();
    $employee = Employee::factory()->create([
        'tenant_id' => $tenant->id,
        'salary_cents' => 500000,
    ]);
    $user = createUser(['role' => UserRole::EMPLOYEE, 'employee_id' => $employee->id], $tenant);
    test()->actingAs($user);

    $response = test()->getJson("http://{$tenant->subdomain}.ethr.test/api/v1/dashboard/employee");

    $response->assertOk()
        ->assertJsonStructure([
            'attendance_today',
            'leave_balances',
            'latest_payslip',
            'upcoming_holidays',
        ]);
});

test('dashboard shows attendance status', function () {
    $tenant = createTenant();
    $employee = Employee::factory()->create(['tenant_id' => $tenant->id]);
    $user = createUser(['role' => UserRole::EMPLOYEE, 'employee_id' => $employee->id], $tenant);
    test()->actingAs($user);

    AttendanceRecord::factory()->create([
        'tenant_id' => $tenant->id,
        'employee_id' => $employee->id,
        'date' => now()->format('Y-m-d'),
        'check_in' => now()->subHours(3)->format('H:i:s'),
        'check_out' => null,
    ]);

    $response = test()->getJson("http://{$tenant->subdomain}.ethr.test/api/v1/dashboard/employee");

    $response->assertOk();
    expect($response->json('attendance_today.status'))->toBe('checked_in');
});

test('dashboard shows leave balances', function () {
    $tenant = createTenant();
    $employee = Employee::factory()->create(['tenant_id' => $tenant->id]);
    $user = createUser(['role' => UserRole::EMPLOYEE, 'employee_id' => $employee->id], $tenant);
    test()->actingAs($user);

    $leaveType = LeaveType::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Annual', 'name_am' => 'ዓመታዊ']);
    LeaveBalance::factory()->create([
        'tenant_id' => $tenant->id,
        'employee_id' => $employee->id,
        'leave_type_id' => $leaveType->id,
        'year' => now()->year,
        'entitled_days' => 20,
        'used_days' => 5,
    ]);

    $response = test()->getJson("http://{$tenant->subdomain}.ethr.test/api/v1/dashboard/employee");

    $response->assertOk();
    expect($response->json('leave_balances'))->toHaveCount(1);
    expect((float) $response->json('leave_balances.0.remaining'))->toBe(15.0);
    // Both names travel, so the dashboard can name the type in the reader's
    // language; it sent only the English one (dashboard review, 2026-11-03).
    expect($response->json('leave_balances.0.type'))->toBe('Annual')
        ->and($response->json('leave_balances.0.type_am'))->toBe('ዓመታዊ');
});

test('dashboard leave widget shows the days available, carried and imported days included', function () {
    $tenant = createTenant();
    $employee = Employee::factory()->create(['tenant_id' => $tenant->id]);
    $user = createUser(['role' => UserRole::EMPLOYEE, 'employee_id' => $employee->id], $tenant);
    test()->actingAs($user);

    // 10.0 imported in March: entitled 4.0 and 6.0 kept; 2.0 carried; 8.0 used.
    LeaveBalance::factory()->create([
        'tenant_id' => $tenant->id,
        'employee_id' => $employee->id,
        'leave_type_id' => LeaveType::factory()->create(['tenant_id' => $tenant->id])->id,
        'year' => now()->year,
        'entitled_days' => 4,
        'carried_days' => 2,
        'imported_excess_days' => 6,
        'used_days' => 8,
    ]);

    $response = test()->getJson("http://{$tenant->subdomain}.ethr.test/api/v1/dashboard/employee");

    $response->assertOk();
    expect((float) $response->json('leave_balances.0.entitled'))->toBe(12.0)
        ->and((float) $response->json('leave_balances.0.remaining'))->toBe(4.0);
});

test('dashboard shows upcoming holidays', function () {
    $tenant = createTenant();
    $employee = Employee::factory()->create(['tenant_id' => $tenant->id]);
    $user = createUser(['role' => UserRole::EMPLOYEE, 'employee_id' => $employee->id], $tenant);
    test()->actingAs($user);

    Holiday::factory()->create([
        'tenant_id' => $tenant->id,
        'name' => 'Meskel',
        'date' => now()->addDays(10),
    ]);

    $response = test()->getJson("http://{$tenant->subdomain}.ethr.test/api/v1/dashboard/employee");

    $response->assertOk();
    expect($response->json('upcoming_holidays'))->toHaveCount(1);
    expect($response->json('upcoming_holidays.0.name'))->toBe('Meskel');
});

// ── Directory ──

test('authenticated user can access directory', function () {
    $tenant = createTenant();
    $employee = Employee::factory()->create(['tenant_id' => $tenant->id]);
    $user = createUser(['role' => UserRole::EMPLOYEE, 'employee_id' => $employee->id], $tenant);
    test()->actingAs($user);

    Employee::factory()->count(3)->create(['tenant_id' => $tenant->id]);

    $response = test()->getJson("http://{$tenant->subdomain}.ethr.test/api/v1/directory");

    $response->assertOk()
        ->assertJsonCount(4, 'data');
});

test('directory does not expose sensitive fields', function () {
    $tenant = createTenant();
    $employee = Employee::factory()->create([
        'tenant_id' => $tenant->id,
        'salary_cents' => 500000,
    ]);
    $user = createUser(['role' => UserRole::EMPLOYEE, 'employee_id' => $employee->id], $tenant);
    test()->actingAs($user);

    $response = test()->getJson("http://{$tenant->subdomain}.ethr.test/api/v1/directory");

    $response->assertOk()
        ->assertJsonMissingPath('data.0.salary_cents')
        ->assertJsonMissingPath('data.0.id');
});

test('directory supports search', function () {
    $tenant = createTenant();
    $employee = Employee::factory()->create(['tenant_id' => $tenant->id]);
    $user = createUser(['role' => UserRole::EMPLOYEE, 'employee_id' => $employee->id], $tenant);
    test()->actingAs($user);

    Employee::factory()->create([
        'tenant_id' => $tenant->id,
        'name' => 'Abebe Kebede',
    ]);

    Employee::factory()->create([
        'tenant_id' => $tenant->id,
        'name' => 'Chala Deressa',
    ]);

    $response = test()->getJson("http://{$tenant->subdomain}.ethr.test/api/v1/directory?search=Abebe");

    $response->assertOk();
    expect($response->json('data'))->toHaveCount(1);
    expect($response->json('data.0.name'))->toBe('Abebe Kebede');
});

// ── Announcements ──

test('employee can list published announcements', function () {
    $tenant = createTenant();
    $employee = Employee::factory()->create(['tenant_id' => $tenant->id]);
    $user = createUser(['role' => UserRole::EMPLOYEE, 'employee_id' => $employee->id], $tenant);
    test()->actingAs($user);

    Announcement::factory()->count(2)->create([
        'tenant_id' => $tenant->id,
        'published_by' => $user->id,
    ]);

    Announcement::factory()->draft()->create([
        'tenant_id' => $tenant->id,
        'published_by' => $user->id,
    ]);

    $response = test()->getJson("http://{$tenant->subdomain}.ethr.test/api/v1/announcements");

    $response->assertOk()
        ->assertJsonCount(2, 'data');
});

test('expired announcements are not listed', function () {
    $tenant = createTenant();
    $employee = Employee::factory()->create(['tenant_id' => $tenant->id]);
    $user = createUser(['role' => UserRole::EMPLOYEE, 'employee_id' => $employee->id], $tenant);
    test()->actingAs($user);

    Announcement::factory()->expired()->create([
        'tenant_id' => $tenant->id,
        'published_by' => $user->id,
    ]);

    $response = test()->getJson("http://{$tenant->subdomain}.ethr.test/api/v1/announcements");

    $response->assertOk()
        ->assertJsonCount(0, 'data');
});

test('hr admin can create announcement', function () {
    $tenant = createTenant();
    actingAsUser(['role' => UserRole::HR_ADMIN], $tenant);

    $response = test()->postJson("http://{$tenant->subdomain}.ethr.test/api/v1/announcements", [
        'title' => 'Office Closed Friday',
        'body' => 'The office will be closed this Friday for a national holiday.',
        'priority' => 'high',
    ]);

    $response->assertStatus(201)
        ->assertJsonPath('title', 'Office Closed Friday')
        ->assertJsonPath('priority', 'high')
        ->assertJsonMissingPath('id');
});

test('employee cannot create announcement', function () {
    $tenant = createTenant();
    $employee = Employee::factory()->create(['tenant_id' => $tenant->id]);
    $user = createUser(['role' => UserRole::EMPLOYEE, 'employee_id' => $employee->id], $tenant);
    test()->actingAs($user);

    test()->postJson("http://{$tenant->subdomain}.ethr.test/api/v1/announcements", [
        'title' => 'Test',
        'body' => 'Body text',
    ])->assertForbidden();
});

test('hr admin can update announcement', function () {
    $tenant = createTenant();
    $user = actingAsUser(['role' => UserRole::HR_ADMIN], $tenant);

    $announcement = Announcement::factory()->create([
        'tenant_id' => $tenant->id,
        'published_by' => $user->id,
    ]);

    $response = test()->putJson("http://{$tenant->subdomain}.ethr.test/api/v1/announcements/{$announcement->public_id}", [
        'title' => 'Updated Title',
    ]);

    $response->assertOk()
        ->assertJsonPath('title', 'Updated Title');
});

test('hr admin can delete announcement', function () {
    $tenant = createTenant();
    $user = actingAsUser(['role' => UserRole::HR_ADMIN], $tenant);

    $announcement = Announcement::factory()->create([
        'tenant_id' => $tenant->id,
        'published_by' => $user->id,
    ]);

    test()->deleteJson("http://{$tenant->subdomain}.ethr.test/api/v1/announcements/{$announcement->public_id}")
        ->assertNoContent();
});

test('announcement creation is audit logged', function () {
    $tenant = createTenant();
    actingAsUser(['role' => UserRole::HR_ADMIN], $tenant);

    test()->postJson("http://{$tenant->subdomain}.ethr.test/api/v1/announcements", [
        'title' => 'Important',
        'body' => 'Details here',
    ])->assertStatus(201);

    $this->assertDatabaseHas('audit_log', [
        'action' => 'announcement.created',
    ]);
});

// ── Authentication ──

test('dashboard requires authentication', function () {
    $tenant = createTenant(['subdomain' => 'authtest']);
    test()->getJson('http://authtest.ethr.test/api/v1/dashboard/employee')
        ->assertUnauthorized();
});

test('directory requires authentication', function () {
    $tenant = createTenant(['subdomain' => 'authtest']);
    test()->getJson('http://authtest.ethr.test/api/v1/directory')
        ->assertUnauthorized();
});

// ── Profile Update ──

test('employee can update just their phone via profile', function () {
    $tenant = createTenant();
    $employee = Employee::factory()->create(['tenant_id' => $tenant->id]);
    $user = createUser(['role' => UserRole::EMPLOYEE, 'employee_id' => $employee->id], $tenant);
    test()->actingAs($user);

    test()->putJson("http://{$tenant->subdomain}.ethr.test/api/v1/profile", [
        'phone' => '+251912345678',
    ])->assertOk();

    expect($employee->fresh()->phone)->toBe('+251912345678');
});

test('employee can set their emergency contact via profile', function () {
    $tenant = createTenant();
    $employee = Employee::factory()->create(['tenant_id' => $tenant->id]);
    $user = createUser(['role' => UserRole::EMPLOYEE, 'employee_id' => $employee->id], $tenant);
    test()->actingAs($user);

    test()->putJson("http://{$tenant->subdomain}.ethr.test/api/v1/profile", [
        'emergency_contact_name' => 'Almaz Tesfaye',
        'emergency_contact_phone' => '+251911223344',
    ])->assertOk();

    test()->assertDatabaseHas('employee_emergency_contacts', [
        'employee_id' => $employee->id,
        'name' => 'Almaz Tesfaye',
        'phone' => '+251911223344',
    ]);
});

test('emergency contact phone set via the profile shorthand is canonicalized from local 09... form', function () {
    $tenant = createTenant();
    $employee = Employee::factory()->create(['tenant_id' => $tenant->id]);
    $user = createUser(['role' => UserRole::EMPLOYEE, 'employee_id' => $employee->id], $tenant);
    test()->actingAs($user);

    test()->putJson("http://{$tenant->subdomain}.ethr.test/api/v1/profile", [
        'emergency_contact_name' => 'Local Format',
        'emergency_contact_phone' => '0911223344',
    ])->assertOk();

    test()->assertDatabaseHas('employee_emergency_contacts', [
        'employee_id' => $employee->id,
        'name' => 'Local Format',
        'phone' => '+251911223344',
    ]);
});

test('updating profile emergency contact updates the existing primary contact, not a duplicate', function () {
    $tenant = createTenant();
    $employee = Employee::factory()->create(['tenant_id' => $tenant->id]);
    $employee->emergencyContacts()->create([
        'tenant_id' => $tenant->id,
        'name' => 'Old Name',
        'relationship' => 'parent',
        'phone' => '+251900000000',
        'priority' => 1,
    ]);
    $user = createUser(['role' => UserRole::EMPLOYEE, 'employee_id' => $employee->id], $tenant);
    test()->actingAs($user);

    test()->putJson("http://{$tenant->subdomain}.ethr.test/api/v1/profile", [
        'emergency_contact_name' => 'New Name',
        'emergency_contact_phone' => '+251911999888',
    ])->assertOk();

    expect($employee->emergencyContacts()->count())->toBe(1);
    test()->assertDatabaseHas('employee_emergency_contacts', [
        'employee_id' => $employee->id,
        'name' => 'New Name',
        'phone' => '+251911999888',
    ]);
});
