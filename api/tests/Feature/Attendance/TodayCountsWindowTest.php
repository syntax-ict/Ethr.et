<?php

declare(strict_types=1);

use App\Enums\AttendanceStatus;
use App\Enums\UserRole;
use App\Models\AttendanceRecord;
use App\Models\AttendanceSetting;
use App\Models\Employee;
use App\Models\Tenant;
use App\Services\Attendance\AbsenceWindow;
use Carbon\Carbon;

/*
 * AR-ABS-10 and AR-ABS-11 for the live "today" readers: the organisation's
 * attendance counts, the manager dashboard and the team view. Nobody is absent
 * where attendance is not recorded, or before the attendance start date, and a
 * voided record neither counts as presence nor hides an absence.
 *
 * "Now" is Friday 2026-10-16, 10:00 in Addis Ababa, a workday.
 */

beforeEach(function () {
    test()->travelTo(Carbon::parse('2026-10-16 10:00', 'Africa/Addis_Ababa'));
});

function tcUrl(Tenant $tenant, string $path): string
{
    return "http://{$tenant->subdomain}.ethr.test/api/v1{$path}";
}

function tcStart(Tenant $tenant, string $date): void
{
    AttendanceSetting::query()->updateOrCreate(
        ['tenant_id' => $tenant->id],
        array_merge(AttendanceSetting::defaults(), ['attendance_start_date' => $date]),
    );
    app(AbsenceWindow::class)->forget();
}

/** An organisation with a supervisor, two members who report to them, and an HR admin. */
function tcOrganisation(): array
{
    $tenant = createTenant();
    $supervisorEmployee = Employee::factory()->create(['tenant_id' => $tenant->id, 'hire_date' => '2025-01-01']);
    $supervisor = createUser(['role' => UserRole::SUPERVISOR, 'employee_id' => $supervisorEmployee->id], $tenant);
    $hr = createUser(['role' => UserRole::HR_ADMIN], $tenant);
    [$punched, $missing] = Employee::factory()->count(2)->create([
        'tenant_id' => $tenant->id,
        'supervisor_id' => $supervisorEmployee->id,
        'hire_date' => '2025-01-01',
    ])->all();

    return [$tenant, $supervisor, $hr, $punched, $missing];
}

function tcPunch(Tenant $tenant, Employee $employee, string $date, array $state = []): AttendanceRecord
{
    return AttendanceRecord::factory()->create(array_merge(
        ['tenant_id' => $tenant->id, 'employee_id' => $employee->id, 'date' => $date],
        $state,
    ));
}

test('an organisation that has never recorded attendance has no absences today', function () {
    [$tenant, $supervisor, $hr, , $missing] = tcOrganisation();

    test()->actingAs($hr)->getJson(tcUrl($tenant, '/attendance/today'))
        ->assertOk()
        ->assertJsonPath('present', 0)
        ->assertJsonPath('absent', 0);

    test()->actingAs($supervisor)->getJson(tcUrl($tenant, '/dashboard/manager'))
        ->assertOk()
        ->assertJsonPath('team_attendance.absent', 0);

    $team = test()->actingAs($supervisor)->getJson(tcUrl($tenant, '/team/attendance/today'))->assertOk();
    $statuses = collect($team->json('employees'))->pluck('status', 'public_id')->all();

    expect($statuses[$missing->public_id])->toBe('not_tracked')
        ->and($team->json('summary.absent'))->toBe(0);
});

test('nobody is absent before the attendance start date', function () {
    [$tenant, $supervisor, $hr, $punched, $missing] = tcOrganisation();
    tcPunch($tenant, $punched, '2026-10-16');
    tcStart($tenant, '2026-10-19');

    test()->actingAs($hr)->getJson(tcUrl($tenant, '/attendance/today'))
        ->assertOk()
        ->assertJsonPath('present', 1)
        ->assertJsonPath('absent', 0);

    test()->actingAs($supervisor)->getJson(tcUrl($tenant, '/dashboard/manager'))
        ->assertOk()
        ->assertJsonPath('team_attendance.present', 1)
        ->assertJsonPath('team_attendance.absent', 0);

    $team = test()->actingAs($supervisor)->getJson(tcUrl($tenant, '/team/attendance/today'))->assertOk();

    expect(collect($team->json('employees'))->pluck('status', 'public_id')[$missing->public_id])->toBe('not_tracked');
});

test('from the attendance start date a workday with no record is absent', function () {
    [$tenant, $supervisor, $hr, $punched, $missing] = tcOrganisation();
    tcPunch($tenant, $punched, '2026-10-16');
    tcStart($tenant, '2026-10-16');

    test()->actingAs($hr)->getJson(tcUrl($tenant, '/attendance/today'))
        ->assertOk()
        ->assertJsonPath('absent', 2);

    test()->actingAs($supervisor)->getJson(tcUrl($tenant, '/dashboard/manager'))
        ->assertOk()
        ->assertJsonPath('team_attendance.present', 1)
        ->assertJsonPath('team_attendance.absent', 1);

    $team = test()->actingAs($supervisor)->getJson(tcUrl($tenant, '/team/attendance/today'))->assertOk();

    expect(collect($team->json('employees'))->pluck('status', 'public_id')[$missing->public_id])->toBe('absent')
        ->and($team->json('summary.absent'))->toBe(1);
});

test('a voided record neither counts as present nor hides an absence', function () {
    [$tenant, $supervisor, $hr, $punched, $missing] = tcOrganisation();
    tcPunch($tenant, $punched, '2026-10-16');
    tcPunch($tenant, $missing, '2026-10-16', ['status' => AttendanceStatus::VOIDED]);
    tcStart($tenant, '2026-10-16');

    $today = test()->actingAs($hr)->getJson(tcUrl($tenant, '/attendance/today'))->assertOk();

    expect($today->json('present'))->toBe(1)
        ->and($today->json('absent'))->toBe(2);

    test()->actingAs($supervisor)->getJson(tcUrl($tenant, '/dashboard/manager'))
        ->assertOk()
        ->assertJsonPath('team_attendance.present', 1)
        ->assertJsonPath('team_attendance.absent', 1);
});

test('the team summary lists no day before the attendance start date', function () {
    [$tenant, $supervisor, , $punched] = tcOrganisation();
    tcPunch($tenant, $punched, '2026-10-14');
    tcStart($tenant, '2026-10-14');

    $response = test()->actingAs($supervisor)
        ->getJson(tcUrl($tenant, '/team/attendance/summary?period=weekly'))
        ->assertOk();

    $days = collect($response->json('data'))->keyBy('date');

    expect($days->keys()->all())->toBe(['2026-10-14', '2026-10-15', '2026-10-16'])
        ->and($days['2026-10-14'])->toMatchArray(['present' => 1, 'absent' => 1])
        ->and($days['2026-10-15']['absent'])->toBe(2)
        ->and($days['2026-10-16']['absent'])->toBe(2);
});

test('the team summary is empty where attendance is not recorded', function () {
    [$tenant, $supervisor] = tcOrganisation();

    test()->actingAs($supervisor)
        ->getJson(tcUrl($tenant, '/team/attendance/summary?period=weekly'))
        ->assertOk()
        ->assertJsonPath('data', []);
});

test('the team summary leaves a voided record out of presence', function () {
    [$tenant, $supervisor, , $punched, $missing] = tcOrganisation();
    tcPunch($tenant, $punched, '2026-10-14');
    tcPunch($tenant, $missing, '2026-10-14', ['status' => AttendanceStatus::VOIDED]);
    tcStart($tenant, '2026-10-14');

    $day = collect(test()->actingAs($supervisor)
        ->getJson(tcUrl($tenant, '/team/attendance/summary?period=weekly'))
        ->assertOk()
        ->json('data'))->firstWhere('date', '2026-10-14');

    expect($day)->toMatchArray(['present' => 1, 'absent' => 1]);
});

test('the team summary keeps a day before the start date that holds attended records, with nobody absent', function () {
    [$tenant, $supervisor, , $punched] = tcOrganisation();
    // A trial punch on the 12th, then HR starts attendance on the 14th.
    tcPunch($tenant, $punched, '2026-10-12');
    tcPunch($tenant, $punched, '2026-10-14');
    tcStart($tenant, '2026-10-14');

    $days = collect(test()->actingAs($supervisor)
        ->getJson(tcUrl($tenant, '/team/attendance/summary?period=weekly'))
        ->assertOk()
        ->json('data'))->keyBy('date');

    expect($days['2026-10-12'])->toMatchArray(['present' => 1, 'absent' => 0])
        ->and($days->has('2026-10-13'))->toBeFalse()
        ->and($days['2026-10-14'])->toMatchArray(['present' => 1, 'absent' => 1]);
});

test('the team list reads a member with only a voided record as absent', function () {
    [$tenant, $supervisor, , $punched, $missing] = tcOrganisation();
    tcPunch($tenant, $punched, '2026-10-16');
    tcPunch($tenant, $missing, '2026-10-16', ['status' => AttendanceStatus::VOIDED]);
    tcStart($tenant, '2026-10-16');

    $team = test()->actingAs($supervisor)->getJson(tcUrl($tenant, '/team/attendance/today'))->assertOk();
    $statuses = collect($team->json('employees'))->pluck('status', 'public_id')->all();

    expect($statuses[$missing->public_id])->toBe('absent')
        ->and($team->json('summary.absent'))->toBe(1);
});

test('a record that holds only a check-out is attendance in the organisation counts', function () {
    [$tenant, , $hr, $punched] = tcOrganisation();
    tcPunch($tenant, $punched, '2026-10-16', ['check_in' => null, 'check_out' => Carbon::parse('2026-10-16 09:00', 'Africa/Addis_Ababa')]);
    tcStart($tenant, '2026-10-16');

    $today = test()->actingAs($hr)->getJson(tcUrl($tenant, '/attendance/today'))->assertOk();

    expect($today->json('present'))->toBe(1)
        ->and($today->json('absent'))->toBe(2);
});
