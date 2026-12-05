<?php

declare(strict_types=1);

use App\Enums\AttendanceSource;
use App\Enums\AttendanceStatus;
use App\Enums\UserRole;
use App\Models\AttendanceRecord;
use App\Models\Employee;
use App\Services\Attendance\AttendanceEngine;
use App\Services\Attendance\AttendanceInput;
use App\Services\Attendance\PunchOutcome;
use App\Services\CurrentTenant;
use Illuminate\Support\Carbon;

/*
 * AR-DAY-16, ruled 2026-12-05 with the minute cut (AR-CLOCK-06): a check-out in the same cut minute as the check-in
 * of the person's open record is a double tap, answered as "already checked in", and the record stays open.
 */

afterEach(fn () => Carbon::setTestNow());

function smSetUp(): array
{
    Carbon::setTestNow('2026-10-13 12:00:00');
    $tenant = createTenant(['timezone' => 'Africa/Addis_Ababa']);
    app(CurrentTenant::class)->set($tenant);

    return [$tenant, Employee::factory()->create(['tenant_id' => $tenant->id])];
}

function smPunch(object $tenant, Employee $employee, AttendanceSource $source, string $type, ?string $at, string $key)
{
    return app(AttendanceEngine::class)->record(new AttendanceInput(
        employeeId: $employee->id, tenantId: $tenant->id, source: $source, type: $type,
        idempotencyKey: $key, occurredAt: $at === null ? null : "2026-10-13T{$at}Z",
    ));
}

function smLive(Employee $employee)
{
    return AttendanceRecord::where('employee_id', $employee->id)->where('status', '!=', AttendanceStatus::VOIDED);
}

function smUrl(object $tenant, string $path): string
{
    return "http://{$tenant->subdomain}.ethr.test/api/v1/{$path}";
}

it('answers a check-out in the check-in minute as a duplicate and keeps the record open (AR-DAY-16)', function () {
    [$tenant, $employee] = smSetUp();

    smPunch($tenant, $employee, AttendanceSource::MOBILE, 'check_in', '05:45:10', 'in-1');
    $second = smPunch($tenant, $employee, AttendanceSource::MOBILE, 'check_out', '05:45:40', 'out-1');

    expect($second->wasDuplicate)->toBeTrue()
        ->and($second->outcome->code)->toBe(PunchOutcome::ALREADY_CHECKED_IN)
        ->and($second->record->check_out)->toBeNull();

    $record = smLive($employee)->sole();
    expect($record->check_out)->toBeNull();
    $entry = collect($record->metadata['punches'])->first(fn ($p) => $p['kind'] === 'check_out');
    expect($entry['outcome'])->toBe('duplicate')->and($entry['key'])->toBe('out-1');
    expect($record->metadata)->not->toHaveKey('checkout_idempotency_key');

    // The real departure closes that same record.
    $out = smPunch($tenant, $employee, AttendanceSource::MOBILE, 'check_out', '14:00:20', 'out-2');
    expect($out->wasDuplicate)->toBeFalse();
    $record = smLive($employee)->sole();
    expect($record->check_in->format('H:i'))->toBe('05:45')
        ->and($record->check_out->format('H:i'))->toBe('14:00');
});

it('closes the record when the check-out falls in the next minute (AR-DAY-16)', function () {
    [$tenant, $employee] = smSetUp();

    smPunch($tenant, $employee, AttendanceSource::MOBILE, 'check_in', '05:45:10', 'in-1');
    $out = smPunch($tenant, $employee, AttendanceSource::MOBILE, 'check_out', '05:46:00', 'out-1');

    expect($out->wasDuplicate)->toBeFalse();
    expect(smLive($employee)->sole()->check_out->format('H:i'))->toBe('05:46');
});

it('cuts a stored check-in that kept its seconds before comparing (AR-DAY-16)', function () {
    [$tenant, $employee] = smSetUp();

    $record = AttendanceRecord::factory()->create([
        'tenant_id' => $tenant->id, 'employee_id' => $employee->id, 'date' => '2026-10-13',
        'check_in' => '2026-10-13 05:45:10', 'check_out' => null, 'source' => AttendanceSource::MOBILE,
        'status' => AttendanceStatus::PRESENT,
    ]);

    $result = smPunch($tenant, $employee, AttendanceSource::MOBILE, 'check_out', '05:45:50', 'out-1');

    expect($result->wasDuplicate)->toBeTrue()
        ->and($record->fresh()->check_out)->toBeNull();
});

it('recognises the retry of a same-minute check-out minutes later and does not close the day (AR-DAY-16)', function () {
    [$tenant, $employee] = smSetUp();

    smPunch($tenant, $employee, AttendanceSource::MOBILE, 'check_in', '05:45:10', 'in-1');
    expect(smPunch($tenant, $employee, AttendanceSource::MOBILE, 'check_out', '05:45:40', 'K')->wasDuplicate)->toBeTrue();

    // The phone's "unsent" offer retries the same key, dated by the server's clock two minutes on.
    Carbon::setTestNow('2026-10-13 05:47:40');
    $retry = smPunch($tenant, $employee, AttendanceSource::MOBILE, 'check_out', null, 'K');

    expect($retry->wasDuplicate)->toBeTrue()
        ->and($retry->outcome->code)->toBe(PunchOutcome::ALREADY_CHECKED_IN)
        ->and(smLive($employee)->sole()->check_out)->toBeNull();

    // A later real check-out under a new key closes it.
    Carbon::setTestNow('2026-10-13 14:00:30');
    $out = smPunch($tenant, $employee, AttendanceSource::MOBILE, 'check_out', null, 'K2');
    expect($out->wasDuplicate)->toBeFalse()
        ->and(smLive($employee)->sole()->check_out->format('H:i'))->toBe('14:00');

    // And the first key still replays the first answer after the day is closed.
    $again = smPunch($tenant, $employee, AttendanceSource::MOBILE, 'check_out', null, 'K');
    expect($again->wasDuplicate)->toBeTrue()
        ->and($again->outcome->code)->toBe(PunchOutcome::ALREADY_CHECKED_IN)
        ->and(smLive($employee)->sole()->check_out->format('H:i'))->toBe('14:00');
});

it('answers a directed device out in the check-in minute as a duplicate (AR-DAY-16)', function () {
    [$tenant, $employee] = smSetUp();

    smPunch($tenant, $employee, AttendanceSource::BIOMETRIC, 'check_in', '05:45:10', 'd-in');
    $out = smPunch($tenant, $employee, AttendanceSource::BIOMETRIC, 'check_out', '05:45:30', 'd-out');

    expect($out->wasDuplicate)->toBeTrue()
        ->and($out->outcome->code)->toBe(PunchOutcome::ALREADY_CHECKED_IN)
        ->and(smLive($employee)->sole()->check_out)->toBeNull();
});

it('does not treat a typed manual entry as a double tap (AR-DAY-16)', function () {
    [$tenant, $employee] = smSetUp();

    smPunch($tenant, $employee, AttendanceSource::MOBILE, 'check_in', '05:45:10', 'in-1');
    $out = smPunch($tenant, $employee, AttendanceSource::MANUAL, 'check_out', '05:45:40', 'man-out');

    expect($out->wasDuplicate)->toBeFalse();
});

it('reports a queued check-out in the check-in minute as a duplicate from offline sync (AR-DAY-16)', function () {
    [$tenant, $employee] = smSetUp();
    test()->actingAs(createUser(['role' => UserRole::EMPLOYEE, 'employee_id' => $employee->id], $tenant));

    $records = [
        ['idempotency_key' => 'q-in', 'type' => 'check_in', 'timestamp' => '2026-10-13T05:45:10Z', 'offline_token' => 'tok-1'],
        ['idempotency_key' => 'q-out', 'type' => 'check_out', 'timestamp' => '2026-10-13T05:45:40Z', 'offline_token' => 'tok-1'],
    ];
    $results = test()->postJson(smUrl($tenant, 'attendance/sync'), [
        'records' => array_map(fn ($r) => $r + ['employee_public_id' => $employee->public_id], $records),
    ])->assertOk()->json('results');

    expect($results[0]['status'])->toBe('created')
        ->and($results[1]['status'])->toBe('duplicate')
        ->and(smLive($employee)->sole()->check_out)->toBeNull();
});

it('answers the mobile check-out endpoint with was_duplicate and already_checked_in (AR-DAY-16)', function () {
    [$tenant, $employee] = smSetUp();
    test()->actingAs(createUser(['role' => UserRole::EMPLOYEE, 'employee_id' => $employee->id], $tenant));

    Carbon::setTestNow('2026-10-13 05:45:10');
    test()->postJson(smUrl($tenant, 'attendance/mobile/check-in'), [
        'idempotency_key' => 'm-in', 'latitude' => 9.0192, 'longitude' => 38.7525,
    ])->assertCreated();

    Carbon::setTestNow('2026-10-13 05:45:40');
    test()->postJson(smUrl($tenant, 'attendance/mobile/check-out'), [
        'idempotency_key' => 'm-out', 'latitude' => 9.0192, 'longitude' => 38.7525,
    ])->assertOk()
        ->assertJsonPath('was_duplicate', true)
        ->assertJsonPath('outcome.code', 'already_checked_in');

    expect(smLive($employee)->sole()->check_out)->toBeNull();
});

it('answers the kiosk attendance endpoint with was_duplicate and already_checked_in (AR-DAY-16)', function () {
    [$tenant, $employee] = smSetUp();
    $employee->update(['employee_code' => 'SM-1']);
    test()->actingAs(createUser(['role' => UserRole::EMPLOYEE, 'employee_id' => $employee->id], $tenant));

    Carbon::setTestNow('2026-10-13 05:45:10');
    test()->postJson(smUrl($tenant, 'attendance/kiosk'), [
        'idempotency_key' => 'k-in', 'employee_code' => 'SM-1', 'type' => 'check_in',
    ])->assertCreated();

    Carbon::setTestNow('2026-10-13 05:45:40');
    test()->postJson(smUrl($tenant, 'attendance/kiosk'), [
        'idempotency_key' => 'k-out', 'employee_code' => 'SM-1', 'type' => 'check_out',
    ])->assertOk()
        ->assertJsonPath('was_duplicate', true)
        ->assertJsonPath('outcome.code', 'already_checked_in');

    expect(smLive($employee)->sole()->check_out)->toBeNull();
});
