<?php

declare(strict_types=1);

use App\Enums\AttendanceSource;
use App\Models\AttendanceRecord;
use App\Models\Employee;
use App\Services\Attendance\AttendanceEngine;
use App\Services\Attendance\AttendanceInput;
use App\Services\CurrentTenant;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/*
 * AR-CLOCK-06, ruled 2026-12-01: a punch time is cut to the whole minute when it
 * is recorded, and stored and shown cut. The device's raw time stays in the
 * punch log. A record stored before the rule keeps its seconds.
 */

afterEach(fn () => Carbon::setTestNow());

it('stores a punch cut to the minute and keeps the device time in the punch log', function () {
    Carbon::setTestNow('2026-10-13 06:00:00');
    $tenant = createTenant(['timezone' => 'Africa/Addis_Ababa']);
    app(CurrentTenant::class)->set($tenant);
    $employee = Employee::factory()->create(['tenant_id' => $tenant->id]);
    $engine = app(AttendanceEngine::class);

    $in = $engine->record(new AttendanceInput(
        employeeId: $employee->id, tenantId: $tenant->id, source: AttendanceSource::MOBILE, type: 'check_in',
        idempotencyKey: 'cut-in', occurredAt: '2026-10-13T05:45:30Z',
    ));
    $out = $engine->record(new AttendanceInput(
        employeeId: $employee->id, tenantId: $tenant->id, source: AttendanceSource::MOBILE, type: 'check_out',
        idempotencyKey: 'cut-out', occurredAt: '2026-10-13T14:30:59Z',
    ));

    $record = $out->record->fresh();
    expect($record->check_in->utc()->format('H:i:s'))->toBe('05:45:00')
        ->and($record->check_out->utc()->format('H:i:s'))->toBe('14:30:00')
        ->and($in->record->is($record))->toBeTrue();

    $log = collect($record->metadata['punches'])->pluck('at', 'kind');
    expect(Carbon::parse($log['check_in'])->utc()->format('H:i:s'))->toBe('05:45:30')
        ->and(Carbon::parse($log['check_out'])->utc()->format('H:i:s'))->toBe('14:30:59');
});

it('cuts a time set on the model by any writer, and leaves the caller\'s instance and old rows alone', function () {
    $tenant = createTenant();
    app(CurrentTenant::class)->set($tenant);
    $employee = Employee::factory()->create(['tenant_id' => $tenant->id]);

    $moment = Carbon::parse('2026-10-13 05:45:30', 'UTC');
    $record = AttendanceRecord::factory()->create([
        'tenant_id' => $tenant->id, 'employee_id' => $employee->id,
        'check_in' => $moment, 'check_out' => '2026-10-13 14:30:59',
    ]);

    expect($record->fresh()->check_in->format('H:i:s'))->toBe('05:45:00')
        ->and($record->fresh()->check_out->format('H:i:s'))->toBe('14:30:00')
        ->and($moment->format('H:i:s'))->toBe('05:45:30');

    // A row stored before the rule keeps its seconds when it is read.
    DB::table('attendance_records')->where('id', $record->id)->update(['check_in' => '2026-10-13 05:45:30']);
    expect($record->fresh()->check_in->format('H:i:s'))->toBe('05:45:30');
});
