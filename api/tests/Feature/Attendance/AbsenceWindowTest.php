<?php

declare(strict_types=1);

use App\Enums\AttendanceStatus;
use App\Models\AttendanceRecord;
use App\Models\AttendanceSetting;
use App\Models\Employee;
use App\Services\Attendance\AbsenceWindow;
use Carbon\Carbon;

/*
 * AR-ABS-10 and AR-ABS-11: the days a missing record may be read as absent.
 *
 * "Now" is Friday 2026-10-16, 10:00 in Addis Ababa, so yesterday is Thursday
 * 2026-10-15. The span read is the week Monday 2026-10-12 to Sunday 2026-10-18
 * unless a test says otherwise.
 */

beforeEach(function () {
    test()->travelTo(Carbon::parse('2026-10-16 10:00', 'Africa/Addis_Ababa'));
});

function awWindow(int $tenantId, string $from = '2026-10-12', string $to = '2026-10-18'): ?array
{
    // A fresh instance: the scoped one remembers what it read.
    return (new AbsenceWindow)->for($tenantId, Carbon::parse($from), Carbon::parse($to));
}

function awRecord(int $tenantId, Employee $employee, string $date, array $state = []): AttendanceRecord
{
    return AttendanceRecord::factory()->create(array_merge(
        ['tenant_id' => $tenantId, 'employee_id' => $employee->id, 'date' => $date],
        $state,
    ));
}

function awStart(int $tenantId, ?string $date): void
{
    AttendanceSetting::query()->updateOrCreate(
        ['tenant_id' => $tenantId],
        array_merge(AttendanceSetting::defaults(), ['attendance_start_date' => $date]),
    );
}

test('an organisation with no record has no window', function () {
    $tenant = createTenant();
    Employee::factory()->create(['tenant_id' => $tenant->id]);

    expect(awWindow($tenant->id))->toBeNull();
});

test('a voided record is not attendance, even with punches', function () {
    $tenant = createTenant();
    $employee = Employee::factory()->create(['tenant_id' => $tenant->id]);
    awRecord($tenant->id, $employee, '2026-10-13', ['status' => AttendanceStatus::VOIDED]);

    expect(awWindow($tenant->id))->toBeNull();
});

test('a record that holds no punch is not attendance', function () {
    $tenant = createTenant();
    $employee = Employee::factory()->create(['tenant_id' => $tenant->id]);
    awRecord($tenant->id, $employee, '2026-10-13', ['check_in' => null, 'check_out' => null]);

    expect(awWindow($tenant->id))->toBeNull();
});

test('a record dated today does not count until today is over', function () {
    $tenant = createTenant();
    $employee = Employee::factory()->create(['tenant_id' => $tenant->id]);
    awRecord($tenant->id, $employee, '2026-10-16');

    expect(awWindow($tenant->id))->toBeNull();
});

test('a record outside the span never counts', function () {
    $tenant = createTenant();
    $employee = Employee::factory()->create(['tenant_id' => $tenant->id]);
    awRecord($tenant->id, $employee, '2026-10-06');

    expect(awWindow($tenant->id))->toBeNull()
        // The same record is in the span of the week before.
        ->and(awWindow($tenant->id, '2026-10-05', '2026-10-11'))->toBe(['2026-10-06', '2026-10-11']);
});

test('without HR\'s date the window starts at the first attended record, from anyone', function () {
    $tenant = createTenant();
    $employee = Employee::factory()->create(['tenant_id' => $tenant->id]);
    $peer = Employee::factory()->create(['tenant_id' => $tenant->id]);
    awRecord($tenant->id, $employee, '2026-10-14');
    awRecord($tenant->id, $peer, '2026-10-13');
    // Voided and punchless records earlier than both do not move the start.
    awRecord($tenant->id, $peer, '2026-10-01', ['status' => AttendanceStatus::VOIDED]);
    awRecord($tenant->id, $peer, '2026-10-02', ['check_in' => null, 'check_out' => null]);

    expect(awWindow($tenant->id))->toBe(['2026-10-13', '2026-10-15'])
        ->and((new AbsenceWindow)->startDate($tenant->id))->toBe('2026-10-13');
});

test('HR\'s date after a test punch wins over the first record', function () {
    $tenant = createTenant();
    $employee = Employee::factory()->create(['tenant_id' => $tenant->id]);
    awRecord($tenant->id, $employee, '2026-10-05');
    awRecord($tenant->id, $employee, '2026-10-13');
    awStart($tenant->id, '2026-10-12');

    expect(awWindow($tenant->id, '2026-10-01', '2026-10-18'))->toBe(['2026-10-12', '2026-10-15']);
});

test('HR\'s date in the future leaves no window', function () {
    $tenant = createTenant();
    $employee = Employee::factory()->create(['tenant_id' => $tenant->id]);
    awRecord($tenant->id, $employee, '2026-10-13');
    awStart($tenant->id, '2026-10-20');

    expect(awWindow($tenant->id))->toBeNull();
});

test('HR\'s date earlier than the first record opens the window from HR\'s date', function () {
    $tenant = createTenant();
    $employee = Employee::factory()->create(['tenant_id' => $tenant->id]);
    awRecord($tenant->id, $employee, '2026-10-14');
    awStart($tenant->id, '2026-10-01');

    expect(awWindow($tenant->id, '2026-10-01', '2026-10-18'))->toBe(['2026-10-01', '2026-10-15'])
        ->and(awWindow($tenant->id))->toBe(['2026-10-12', '2026-10-15']);
});

test('a record before HR\'s date still shows that attendance is recorded', function () {
    $tenant = createTenant();
    $employee = Employee::factory()->create(['tenant_id' => $tenant->id]);
    awRecord($tenant->id, $employee, '2026-10-05');
    awStart($tenant->id, '2026-10-12');

    // AR-ABS-10 reads the span; AR-ABS-11 only moves where absences begin.
    expect(awWindow($tenant->id, '2026-10-01', '2026-10-18'))->toBe(['2026-10-12', '2026-10-15']);
});

test('another organisation\'s records never count', function () {
    $tenant = createTenant();
    $other = createTenant();
    $stranger = Employee::factory()->create(['tenant_id' => $other->id]);
    awRecord($other->id, $stranger, '2026-10-13');
    awStart($other->id, '2026-10-01');

    expect(awWindow($tenant->id))->toBeNull()
        ->and((new AbsenceWindow)->startDate($tenant->id))->toBeNull()
        ->and(awWindow($other->id))->toBe(['2026-10-12', '2026-10-15']);
});

test('contains reads the window inclusively', function () {
    expect(AbsenceWindow::contains(null, '2026-10-13'))->toBeFalse()
        ->and(AbsenceWindow::contains(['2026-10-13', '2026-10-15'], '2026-10-12'))->toBeFalse()
        ->and(AbsenceWindow::contains(['2026-10-13', '2026-10-15'], '2026-10-13'))->toBeTrue()
        ->and(AbsenceWindow::contains(['2026-10-13', '2026-10-15'], '2026-10-15'))->toBeTrue()
        ->and(AbsenceWindow::contains(['2026-10-13', '2026-10-15'], '2026-10-16'))->toBeFalse();
});
