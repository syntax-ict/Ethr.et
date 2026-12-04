<?php

declare(strict_types=1);

use App\Models\AttendanceRecord;
use App\Models\Employee;
use App\Services\CurrentTenant;
use Illuminate\Support\Facades\DB;

/*
 * A value written back unchanged is not cut and does not dirty the row (AR-CLOCK-06): a record stored with
 * seconds before the rule keeps them when a merge writes its own check_in back.
 */

it('keeps the seconds of a stored row when the same value is written back, and cuts a new value', function () {
    $tenant = createTenant();
    app(CurrentTenant::class)->set($tenant);
    $employee = Employee::factory()->create(['tenant_id' => $tenant->id]);
    $record = AttendanceRecord::factory()->create(['tenant_id' => $tenant->id, 'employee_id' => $employee->id]);
    DB::table('attendance_records')->where('id', $record->id)->update(['check_in' => '2026-10-13 05:45:30']);

    $stored = AttendanceRecord::find($record->id);
    $stored->check_in = $stored->check_in;

    expect($stored->isDirty('check_in'))->toBeFalse();
    $stored->save();
    expect(AttendanceRecord::find($record->id)->check_in->format('H:i:s'))->toBe('05:45:30');

    $stored->check_in = '2026-10-13 05:50:45';
    expect($stored->check_in->format('H:i:s'))->toBe('05:50:00');
});

it('takes a value written back after a change, because the row is no longer as stored (AR-CLOCK-06)', function () {
    $tenant = createTenant();
    app(CurrentTenant::class)->set($tenant);
    $employee = Employee::factory()->create(['tenant_id' => $tenant->id]);
    $record = AttendanceRecord::factory()->create(['tenant_id' => $tenant->id, 'employee_id' => $employee->id]);
    DB::table('attendance_records')->where('id', $record->id)->update(['check_in' => '2026-10-13 05:00:00']);

    $stored = AttendanceRecord::find($record->id);
    $stored->check_in = '2026-10-13 06:00:00';
    $stored->check_in = '2026-10-13 05:00:00';

    expect($stored->check_in->format('H:i:s'))->toBe('05:00:00')
        ->and($stored->isDirty('check_in'))->toBeFalse();
});
