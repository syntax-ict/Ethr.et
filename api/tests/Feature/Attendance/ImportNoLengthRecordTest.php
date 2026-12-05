<?php

declare(strict_types=1);

use App\Enums\UserRole;
use App\Models\AttendanceRecord;
use App\Models\Employee;
use Illuminate\Http\UploadedFile;

// AR-OT-16 (Decided 2026-12-05): a record of no length cannot be recorded. Manual entry and corrections already refuse it; the
// CSV import read a check-out equal to the check-in as the same day and stored it.

function importNoLengthWorld(): array
{
    $tenant = createTenant();
    actingAsUser(['role' => UserRole::HR_ADMIN], $tenant);
    $employee = Employee::factory()->create(['tenant_id' => $tenant->id, 'employee_code' => 'NL001']);

    return [$tenant, $employee];
}

it('marks a row whose check-out equals its check-in invalid in the preview', function () {
    [$tenant] = importNoLengthWorld();
    $csv = "employee_code,date,check_in_time,check_out_time\nNL001,2026-06-15,08:30,08:30\nNL001,2026-06-16,08:30,17:30\n";

    $response = test()->postJson("http://{$tenant->subdomain}.ethr.test/api/v1/attendance/import/preview", [
        'file' => UploadedFile::fake()->createWithContent('same.csv', $csv),
    ])->assertOk();

    $response->assertJsonPath('valid', 1)
        ->assertJsonPath('invalid', 1)
        ->assertJsonPath('rows.0.valid', false)
        ->assertJsonPath('rows.0.errors.0', 'check_out_time must differ from check_in_time, a record of no length cannot be recorded')
        ->assertJsonPath('rows.1.valid', true);
});

it('creates no record for a row whose check-out equals its check-in on commit, and says why', function () {
    [$tenant, $employee] = importNoLengthWorld();

    $response = test()->postJson("http://{$tenant->subdomain}.ethr.test/api/v1/attendance/import/commit", [
        'import_key' => 'no-length',
        'rows' => [
            ['employee_code' => 'NL001', 'date' => '2026-06-15', 'check_in' => '08:30', 'check_out' => '08:30'],
            ['employee_code' => 'NL001', 'date' => '2026-06-16', 'check_in' => '08:30', 'check_out' => '17:30'],
        ],
    ])->assertCreated();

    $response->assertJsonPath('created', 1)
        ->assertJsonPath('errors.0', __('attendance.import_row_no_length', ['row' => 0]));

    expect(AttendanceRecord::where('employee_id', $employee->id)->pluck('date')->map->format('Y-m-d')->all())->toBe(['2026-06-16']);
});

it('still takes a row with no check-out and a night row whose check-out is earlier on the clock', function () {
    [$tenant, $employee] = importNoLengthWorld();

    test()->postJson("http://{$tenant->subdomain}.ethr.test/api/v1/attendance/import/commit", [
        'import_key' => 'still-ok',
        'rows' => [
            ['employee_code' => 'NL001', 'date' => '2026-06-15', 'check_in' => '08:30'],
            ['employee_code' => 'NL001', 'date' => '2026-06-17', 'check_in' => '22:00', 'check_out' => '06:00'],
        ],
    ])->assertCreated()->assertJsonPath('created', 2)->assertJsonPath('errors', []);

    expect(AttendanceRecord::where('employee_id', $employee->id)->count())->toBe(2);
});
