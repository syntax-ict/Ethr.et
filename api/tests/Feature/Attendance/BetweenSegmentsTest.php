<?php

declare(strict_types=1);

use App\Enums\AttendanceSource;
use App\Enums\AttendanceStatus;
use App\Enums\UserRole;
use App\Models\AttendanceRecord;
use App\Models\AttendanceSetting;
use App\Models\Employee;
use App\Models\Shift;
use App\Models\ShiftAssignment;
use App\Models\Tenant;
use App\Services\CurrentTenant;
use Carbon\Carbon;

/*
 * `attendance.between_segments` on GET /attendance/my-shift: a split shift's
 * day that is checked out for now and not over, decided by the server's clock.
 * Monday 12 October 2026 in Addis Ababa; the shift is 08:00-12:00 and
 * 14:00-18:00. `status` stays what it was (`checked_out` once a check-out is
 * set), so every other reader of it is unchanged.
 */
afterEach(fn () => Carbon::setTestNow());

function bsAt(string $time): Carbon
{
    return Carbon::parse("2026-10-12 {$time}", 'Africa/Addis_Ababa')->utc();
}

/** @return array{0: Tenant, 1: Employee, 2: Shift} */
function bsSetup(array $shift = []): array
{
    $tenant = createTenant(['timezone' => 'Africa/Addis_Ababa']);
    AttendanceSetting::create([...AttendanceSetting::defaults(), 'tenant_id' => $tenant->id]);
    app(CurrentTenant::class)->set($tenant);
    $shift = Shift::factory()->create([
        'tenant_id' => $tenant->id,
        'start_time' => '08:00',
        'end_time' => '18:00',
        'split_out_time' => '12:00',
        'split_in_time' => '14:00',
        'crosses_midnight' => false,
        'working_days' => '1,2,3,4,5',
        ...$shift,
    ]);
    $employee = Employee::factory()->create(['tenant_id' => $tenant->id]);
    ShiftAssignment::factory()->create([
        'tenant_id' => $tenant->id,
        'shift_id' => $shift->id,
        'assignable_type' => Employee::class,
        'assignable_id' => $employee->id,
        'effective_from' => '2026-10-01',
    ]);

    return [$tenant, $employee, $shift];
}

function bsRecord(Tenant $tenant, Employee $employee, Shift $shift, string $in, ?string $out, array $extra = []): AttendanceRecord
{
    return AttendanceRecord::factory()->create([
        'tenant_id' => $tenant->id,
        'employee_id' => $employee->id,
        'shift_id' => $shift->id,
        'date' => '2026-10-12',
        'source' => AttendanceSource::MOBILE,
        'status' => AttendanceStatus::PRESENT,
        'check_in' => bsAt($in),
        'check_out' => $out === null ? null : bsAt($out),
        ...$extra,
    ]);
}

/** @return array<string, mixed> */
function bsRead(Tenant $tenant, Employee $employee): array
{
    actingAsUser(['role' => UserRole::EMPLOYEE, 'employee_id' => $employee->id], $tenant);

    return test()->getJson("http://{$tenant->subdomain}.ethr.test/api/v1/attendance/my-shift")
        ->assertOk()
        ->json('attendance');
}

it('is true on a split shift checked out at midday, before its end', function () {
    Carbon::setTestNow(bsAt('12:30'));
    [$tenant, $employee, $shift] = bsSetup();
    bsRecord($tenant, $employee, $shift, '08:00', '12:00');

    $attendance = bsRead($tenant, $employee);

    expect($attendance['between_segments'])->toBeTrue()
        ->and($attendance['status'])->toBe('checked_out');
});

it('is still true after the second segment started if the person has not come back', function () {
    Carbon::setTestNow(bsAt('15:00'));
    [$tenant, $employee, $shift] = bsSetup();
    bsRecord($tenant, $employee, $shift, '08:00', '12:00');

    expect(bsRead($tenant, $employee)['between_segments'])->toBeTrue();
});

it('is false before the midday check-out, with the record open', function () {
    Carbon::setTestNow(bsAt('10:00'));
    [$tenant, $employee, $shift] = bsSetup();
    bsRecord($tenant, $employee, $shift, '08:00', null);

    $attendance = bsRead($tenant, $employee);

    expect($attendance['between_segments'])->toBeFalse()
        ->and($attendance['status'])->toBe('checked_in');
});

it('is false once the person is back, the same record reopened', function () {
    Carbon::setTestNow(bsAt('14:05'));
    [$tenant, $employee, $shift] = bsSetup();
    bsRecord($tenant, $employee, $shift, '08:00', null);

    expect(bsRead($tenant, $employee)['between_segments'])->toBeFalse();
});

it('is false after the final check-out once the shift has ended', function () {
    Carbon::setTestNow(bsAt('18:30'));
    [$tenant, $employee, $shift] = bsSetup();
    bsRecord($tenant, $employee, $shift, '08:00', '18:00');

    $attendance = bsRead($tenant, $employee);

    expect($attendance['between_segments'])->toBeFalse()
        ->and($attendance['status'])->toBe('checked_out');
});

it('is false with no record at all', function () {
    Carbon::setTestNow(bsAt('12:30'));
    [$tenant, $employee] = bsSetup();

    expect(bsRead($tenant, $employee)['between_segments'])->toBeFalse();
});

it('is false on an ordinary shift at lunch', function () {
    Carbon::setTestNow(bsAt('12:30'));
    [$tenant, $employee, $shift] = bsSetup(['split_out_time' => null, 'split_in_time' => null]);
    bsRecord($tenant, $employee, $shift, '08:00', '12:00');

    $attendance = bsRead($tenant, $employee);

    expect($attendance['between_segments'])->toBeFalse()
        ->and($attendance['status'])->toBe('checked_out');
});

it('is false when the system closed the record', function () {
    Carbon::setTestNow(bsAt('12:30'));
    [$tenant, $employee, $shift] = bsSetup();
    bsRecord($tenant, $employee, $shift, '08:00', '12:00', ['metadata' => ['auto_checkout' => true]]);

    $attendance = bsRead($tenant, $employee);

    expect($attendance['between_segments'])->toBeFalse()
        ->and($attendance['auto_checked_out'])->toBeTrue();
});

it('is false for a voided record', function () {
    Carbon::setTestNow(bsAt('12:30'));
    [$tenant, $employee, $shift] = bsSetup();
    bsRecord($tenant, $employee, $shift, '08:00', '12:00', ['status' => AttendanceStatus::VOIDED]);

    expect(bsRead($tenant, $employee)['between_segments'])->toBeFalse();
});

it('is false after the day\'s real final check-out, even before the shift end', function () {
    // Returned at 14:00 and out at 17:50, seen at 17:55: the day is done.
    Carbon::setTestNow(bsAt('17:55'));
    [$tenant, $employee, $shift] = bsSetup();
    bsRecord($tenant, $employee, $shift, '08:00', '17:50');

    expect(bsRead($tenant, $employee)['between_segments'])->toBeFalse();
});

it('is false for a check-out in the second segment, out at 16:00', function () {
    Carbon::setTestNow(bsAt('16:05'));
    [$tenant, $employee, $shift] = bsSetup();
    bsRecord($tenant, $employee, $shift, '08:00', '16:00');

    expect(bsRead($tenant, $employee)['between_segments'])->toBeFalse();
});
