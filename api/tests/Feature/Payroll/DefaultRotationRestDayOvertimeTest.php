<?php

declare(strict_types=1);

use App\Enums\AttendanceStatus;
use App\Models\AttendanceRecord;
use App\Models\Employee;
use App\Models\Shift;
use App\Models\ShiftRotation;
use App\Models\ShiftRotationStep;
use App\Services\Payroll\PayrollEngine;
use App\Services\Payroll\StatutoryRules;
use Carbon\Carbon;

/*
 * A person with no assignment of their own is on the organisation's default
 * rotation (AR-SHIFT-02), and a rotation's rest day is a rest day (AR-SHIFT-03),
 * so work on it is rest day overtime (AR-OT-02, AR-OT-12). Payroll reads the
 * rest days through the shift matcher, as the timesheet does.
 */

it('pays work on the default rotation\'s rest day as rest day overtime (AR-SHIFT-02, AR-SHIFT-03, AR-OT-02, AR-OT-12)', function () {
    $tenant = createTenant();
    $employee = Employee::factory()->create(['tenant_id' => $tenant->id, 'salary_cents' => 500000, 'hire_date' => '2020-01-01']);
    $shift = Shift::factory()->create(['tenant_id' => $tenant->id, 'start_time' => '08:30', 'end_time' => '17:30']);
    // A default rotation of two days, anchored on Tuesday the 13th (AR-SHIFT-08): position 0 has the shift,
    // position 1 has no step. Tuesday the 13th is position 0, Wednesday the 14th is position 1, a rest day.
    $rotation = ShiftRotation::factory()->create([
        'tenant_id' => $tenant->id, 'cycle_days' => 2, 'is_active' => true, 'is_default' => true, 'anchor_date' => '2026-10-13',
    ]);
    ShiftRotationStep::factory()->create([
        'tenant_id' => $tenant->id, 'shift_rotation_id' => $rotation->id, 'day_offset' => 0, 'shift_id' => $shift->id,
    ]);
    // A record on the working day, inside the step's shift, and none of it overtime (AR-OT-01).
    AttendanceRecord::factory()->create([
        'tenant_id' => $tenant->id,
        'employee_id' => $employee->id,
        'shift_id' => null,
        'date' => '2026-10-13',
        'check_in' => Carbon::parse('2026-10-13 08:30', 'Africa/Addis_Ababa')->utc(),
        'check_out' => Carbon::parse('2026-10-13 17:30', 'Africa/Addis_Ababa')->utc(),
        'status' => AttendanceStatus::PRESENT,
    ]);
    AttendanceRecord::factory()->create([
        'tenant_id' => $tenant->id,
        'employee_id' => $employee->id,
        'shift_id' => null,
        'date' => '2026-10-14',
        'check_in' => Carbon::parse('2026-10-14 08:30', 'Africa/Addis_Ababa')->utc(),
        'check_out' => Carbon::parse('2026-10-14 17:30', 'Africa/Addis_Ababa')->utc(),
        'status' => AttendanceStatus::PRESENT,
    ]);

    $start = Carbon::parse('2026-10-01');
    $overtime = app(PayrollEngine::class)->gatherOvertimeByType(
        $employee,
        $start,
        Carbon::parse('2026-10-31'),
        app(StatutoryRules::class)->for($tenant, $start),
    );

    // The 14th: the whole span, 08:30 to 17:30, is 540 minutes of rest day overtime (AR-OT-02, AR-OT-12).
    // The 13th is a working day on the step's shift, ending at its end, so it adds nothing to any bucket.
    expect($overtime['buckets'])->toBe([
        'normal' => 0, 'night' => 0, 'rest_day' => 540, 'holiday' => 0, 'holiday_night' => 0,
    ]);
});
