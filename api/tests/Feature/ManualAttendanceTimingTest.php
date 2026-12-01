<?php

declare(strict_types=1);

use App\Enums\AttendanceSource;
use App\Enums\AttendanceStatus;
use App\Enums\UserRole;
use App\Models\AttendanceConflict;
use App\Models\AttendanceRecord;
use App\Models\Employee;
use App\Models\Shift;
use App\Models\ShiftAssignment;
use App\Models\Tenant;
use App\Services\Attendance\AttendanceEngine;
use App\Services\Attendance\AttendanceInput;
use App\Services\CurrentTenant;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/*
 * A manual entry is checked at the moment HR entered, not the moment HR pressed
 * Save. Until 2026-10-09 the engine stamped the punch "now", matched shifts and
 * looked for clashes there, and the controller moved it to the entered date
 * afterwards. A backdated entry was compared with today's punches, and could
 * merge into one and drag it to the wrong day. A real clash on the entered day
 * was never seen.
 *
 * "Now" is fixed at 2026-10-09 10:00 in Addis Ababa (07:00 UTC).
 */

beforeEach(function () {
    Carbon::setTestNow('2026-10-09 07:00:00');
});

afterEach(function () {
    Carbon::setTestNow();
});

/** @return array{tenant: Tenant, employee: Employee} */
function manualTimingSetup(): array
{
    $tenant = createTenant(['timezone' => 'Africa/Addis_Ababa']);
    actingAsUser(['role' => UserRole::HR_ADMIN], $tenant);
    $employee = Employee::factory()->create(['tenant_id' => $tenant->id]);

    return compact('tenant', 'employee');
}

/** A punch already on record, from another source, at a UTC instant. */
function manualTimingExistingPunch(Tenant $tenant, Employee $employee, string $utc): AttendanceRecord
{
    app(CurrentTenant::class)->set($tenant);

    return app(AttendanceEngine::class)->record(new AttendanceInput(
        employeeId: $employee->id,
        tenantId: $tenant->id,
        source: AttendanceSource::WEB,
        type: 'check_in',
        idempotencyKey: 'existing-'.Str::uuid(),
        occurredAt: $utc,
    ))->record;
}

function manualTimingPost(Tenant $tenant, Employee $employee, string $date, string $in, ?string $out = null)
{
    return test()->postJson("http://{$tenant->subdomain}.ethr.test/api/v1/attendance/manual", array_filter([
        'idempotency_key' => 'manual-'.Str::uuid(),
        'employee_public_id' => $employee->public_id,
        'date' => $date,
        'check_in' => $in,
        'check_out' => $out,
        'reason' => 'Paper sheet',
    ]));
}

it('leaves today\'s punch alone when HR backdates an entry', function () {
    ['tenant' => $tenant, 'employee' => $employee] = manualTimingSetup();

    // Checked in two minutes before HR pressed Save: close enough that a
    // comparison at "now" merged the two.
    $today = manualTimingExistingPunch($tenant, $employee, '2026-10-09T06:58:00Z');

    manualTimingPost($tenant, $employee, '2026-10-08', '08:00', '17:00')->assertCreated();

    $today->refresh();
    expect($today->status)->not->toBe(AttendanceStatus::VOIDED)
        ->and($today->date->format('Y-m-d'))->toBe('2026-10-09')
        ->and(AttendanceConflict::count())->toBe(0);

    $yesterday = AttendanceRecord::where('employee_id', $employee->id)->whereDate('date', '2026-10-08')->sole();
    expect($yesterday->check_in->utc()->format('Y-m-d H:i'))->toBe('2026-10-08 05:00')
        ->and($yesterday->check_out->utc()->format('Y-m-d H:i'))->toBe('2026-10-08 14:00');
});

it('flags a clash with a punch already on the entered day', function () {
    ['tenant' => $tenant, 'employee' => $employee] = manualTimingSetup();

    $existing = manualTimingExistingPunch($tenant, $employee, '2026-10-08T05:00:00Z'); // 08:00 local

    manualTimingPost($tenant, $employee, '2026-10-08', '10:00')->assertCreated(); // two hours later

    $conflict = AttendanceConflict::sole();
    expect($conflict->record_a_id)->toBe($existing->id)
        ->and($conflict->employee_id)->toBe($employee->id);
});

it('merges with a punch minutes away and keeps its check-out', function () {
    ['tenant' => $tenant, 'employee' => $employee] = manualTimingSetup();

    $existing = manualTimingExistingPunch($tenant, $employee, '2026-10-08T05:00:00Z');
    $existing->update(['check_out' => Carbon::parse('2026-10-08T14:00:00Z')]);

    // 08:02 local, no check-out entered.
    manualTimingPost($tenant, $employee, '2026-10-08', '08:02')->assertCreated();

    $live = AttendanceRecord::where('employee_id', $employee->id)
        ->where('status', '!=', AttendanceStatus::VOIDED)
        ->sole();

    expect($live->check_in->utc()->format('H:i'))->toBe('05:00')
        ->and($live->check_out->utc()->format('Y-m-d H:i'))->toBe('2026-10-08 14:00')
        ->and(AttendanceConflict::count())->toBe(0);
});

/*
 * A night shift entered by hand. `after:check_in` refused a check-out earlier
 * on the clock than the check-in, so the 22:00-06:30 night a guard could punch
 * live could not be typed in from the paper register (capture-channel parity,
 * 2026-10-27). The check-out is now the next morning, and the record is dated
 * the night it began, as a live punch is.
 */
it('enters a night that ends the next morning, dated the night it began', function () {
    ['tenant' => $tenant, 'employee' => $employee] = manualTimingSetup();
    $shift = Shift::factory()->create([
        'tenant_id' => $tenant->id,
        'start_time' => '22:00',
        'end_time' => '06:00',
        'crosses_midnight' => true,
        'working_days' => '1,2,3,4,5,6,7',
    ]);
    ShiftAssignment::factory()->create([
        'tenant_id' => $tenant->id,
        'shift_id' => $shift->id,
        'assignable_type' => Employee::class,
        'assignable_id' => $employee->id,
    ]);

    manualTimingPost($tenant, $employee, '2026-10-07', '22:00', '06:30')->assertCreated();

    $record = AttendanceRecord::where('employee_id', $employee->id)->sole();
    expect($record->date->format('Y-m-d'))->toBe('2026-10-07')
        ->and($record->check_in->utc()->format('Y-m-d H:i'))->toBe('2026-10-07 19:00')
        ->and($record->check_out->utc()->format('Y-m-d H:i'))->toBe('2026-10-08 03:30')
        ->and($record->status)->toBe(AttendanceStatus::PRESENT);
});

it('still refuses a check-out no live punch could close, and one equal to the check-in', function (string $out) {
    ['tenant' => $tenant, 'employee' => $employee] = manualTimingSetup();

    // 08:00 to 07:00 would be a 23-hour day: a mistyped time, not a night.
    manualTimingPost($tenant, $employee, '2026-10-07', '08:00', $out)
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['check_out']);

    expect(AttendanceRecord::where('employee_id', $employee->id)->exists())->toBeFalse();
})->with(['next morning, 23 hours on' => '07:00', 'the same minute' => '08:00']);

/*
 * AR-NIGHT-04, ruled 2026-12-01: more than 14 hours is refused, exactly 14 is
 * accepted, so a typed entry and a live check-out (AR-NIGHT-05) agree.
 */
it('accepts a typed night of exactly 14 hours and refuses one minute more', function () {
    ['tenant' => $tenant, 'employee' => $employee] = manualTimingSetup();

    manualTimingPost($tenant, $employee, '2026-10-07', '19:00', '09:01')
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['check_out']);
    expect(AttendanceRecord::where('employee_id', $employee->id)->exists())->toBeFalse();

    manualTimingPost($tenant, $employee, '2026-10-07', '19:00', '09:00')->assertCreated();

    $record = AttendanceRecord::where('employee_id', $employee->id)->sole();
    expect($record->check_in->utc()->format('Y-m-d H:i'))->toBe('2026-10-07 16:00')
        ->and($record->check_out->utc()->format('Y-m-d H:i'))->toBe('2026-10-08 06:00');
});
