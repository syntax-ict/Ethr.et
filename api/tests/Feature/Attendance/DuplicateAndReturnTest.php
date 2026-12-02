<?php

declare(strict_types=1);

use App\Enums\AttendanceSource;
use App\Enums\AttendanceStatus;
use App\Models\AttendanceRecord;
use App\Models\AuditLog;
use App\Models\Employee;
use App\Services\Attendance\AttendanceEngine;
use App\Services\Attendance\AttendanceInput;
use App\Services\CurrentTenant;
use Illuminate\Support\Carbon;

/*
 * AR-DAY-02 and AR-DAY-01, AR-BREAK-01, ruled 2026-12-01 with the minute cut (AR-CLOCK-06).
 */

afterEach(fn () => Carbon::setTestNow());

function dupSetUp(): array
{
    Carbon::setTestNow('2026-10-13 12:00:00');
    $tenant = createTenant(['timezone' => 'Africa/Addis_Ababa']);
    app(CurrentTenant::class)->set($tenant);

    return [$tenant, Employee::factory()->create(['tenant_id' => $tenant->id])];
}

function dupPunch(object $tenant, Employee $employee, AttendanceSource $source, string $type, string $at, string $key)
{
    return app(AttendanceEngine::class)->record(new AttendanceInput(
        employeeId: $employee->id, tenantId: $tenant->id, source: $source, type: $type,
        idempotencyKey: $key, occurredAt: "2026-10-13T{$at}Z",
    ));
}

function dupLive(Employee $employee)
{
    return AttendanceRecord::where('employee_id', $employee->id)->where('status', '!=', AttendanceStatus::VOIDED);
}

it('answers a same-minute tap of the same method as a duplicate, runs the resolver, and recognises its retry', function () {
    [$tenant, $employee] = dupSetUp();

    dupPunch($tenant, $employee, AttendanceSource::WEB, 'check_in', '05:00:10', 'a');
    $second = dupPunch($tenant, $employee, AttendanceSource::WEB, 'check_in', '05:00:50', 'b');

    expect($second->wasDuplicate)->toBeTrue();
    // The resolver ran: one live record, the loser kept (voided) with its key, and the audit row written.
    expect(dupLive($employee)->count())->toBe(1);
    expect(AttendanceRecord::where('idempotency_key', 'b')->where('status', AttendanceStatus::VOIDED)->count())->toBe(1);
    expect(AuditLog::where('action', 'attendance.conflict_deduped')->count())->toBe(1);

    // The retry of key b a moment later is the same punch, not a new voided row.
    Carbon::setTestNow('2026-10-13 12:00:00');
    $before = AttendanceRecord::where('employee_id', $employee->id)->count();
    $retry = dupPunch($tenant, $employee, AttendanceSource::WEB, 'check_in', '05:01:05', 'b');

    expect($retry->wasDuplicate)->toBeTrue()
        ->and(AttendanceRecord::where('employee_id', $employee->id)->count())->toBe($before);
});

it('judges a duplicate per method from every tap on the day, not from the record that survived', function () {
    [$tenant, $employee] = dupSetUp();

    dupPunch($tenant, $employee, AttendanceSource::KIOSK, 'check_in', '05:00:10', 'k1');
    $merged = dupPunch($tenant, $employee, AttendanceSource::MOBILE, 'check_in', '05:00:40', 'm1');
    expect($merged->wasDuplicate)->toBeFalse();

    expect(dupPunch($tenant, $employee, AttendanceSource::KIOSK, 'check_in', '05:00:55', 'k2')->wasDuplicate)->toBeTrue();
    expect(dupPunch($tenant, $employee, AttendanceSource::MOBILE, 'check_in', '05:00:58', 'm2')->wasDuplicate)->toBeTrue();
    expect(dupLive($employee)->count())->toBe(1);
});

it('treats a queued phone tap and a live phone tap as two methods: a repeat, not a duplicate', function () {
    [$tenant, $employee] = dupSetUp();

    dupPunch($tenant, $employee, AttendanceSource::OFFLINE_MOBILE, 'check_in', '05:00:10', 'o1');
    $live = dupPunch($tenant, $employee, AttendanceSource::MOBILE, 'check_in', '05:00:40', 'p1');

    expect($live->wasDuplicate)->toBeFalse()
        ->and(dupLive($employee)->count())->toBe(1);
});

it('reopens the day for a return in the same cut minute as the check-out', function () {
    [$tenant, $employee] = dupSetUp();

    dupPunch($tenant, $employee, AttendanceSource::WEB, 'check_in', '05:00:10', 'r1');
    dupPunch($tenant, $employee, AttendanceSource::WEB, 'check_out', '09:00:20', 'r2');
    $back = dupPunch($tenant, $employee, AttendanceSource::WEB, 'check_in', '09:00:50', 'r3');

    $record = $back->record->fresh();
    expect(dupLive($employee)->count())->toBe(1)
        ->and($record->check_out)->toBeNull()
        ->and(collect($record->metadata['breaks'])->pluck('type')->all())->toBe(['out', 'in'])
        ->and(AuditLog::where('action', 'attendance.day_rejoined')->count())->toBe(1);
});
