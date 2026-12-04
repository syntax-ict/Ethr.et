<?php

declare(strict_types=1);

use App\Http\Resources\AttendanceRecordResource;
use App\Models\AttendanceRecord;
use App\Models\Employee;
use App\Services\CurrentTenant;

/*
 * Characterisation, no register rule (geofence is outside the register): a record's coordinates reach the API as
 * seven-decimal strings, whatever the database driver hands back for the column. The model's `decimal:7` casts do that.
 */

it('returns latitude and longitude as seven-decimal strings', function () {
    $tenant = createTenant();
    app(CurrentTenant::class)->set($tenant);
    $employee = Employee::factory()->create(['tenant_id' => $tenant->id]);
    $record = AttendanceRecord::factory()->create(['tenant_id' => $tenant->id, 'employee_id' => $employee->id, 'latitude' => 9.03, 'longitude' => 38.74]);

    $payload = (new AttendanceRecordResource(AttendanceRecord::find($record->id)))->toArray(request());

    expect($payload['latitude'])->toBe('9.0300000')
        ->and($payload['longitude'])->toBe('38.7400000');
});
