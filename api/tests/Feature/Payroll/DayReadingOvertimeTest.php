<?php

declare(strict_types=1);

use App\Enums\AttendanceSource;
use App\Enums\AttendanceStatus;
use App\Models\AttendanceRecord;
use App\Models\Employee;
use App\Models\Shift;
use App\Models\Tenant;
use App\Services\Attendance\TimesheetLedger;
use App\Services\Payroll\PayrollEngine;
use App\Services\Payroll\PeriodOvertime;
use App\Services\Payroll\StatutoryRules;
use App\Support\WorkingWeek;
use Carbon\Carbon;

/*
 * Overtime of overlapping records (AR-OT-14, R5 and R6; ruled by the owner
 * through the development session on 2026-12-01, amended 2026-12-02; no
 * accountant has signed), read from payroll's side: PeriodOvertime::tally and
 * PayrollEngine::gatherOvertimeByType. For work dates from 2027-01-01 the
 * records of one date that overlap are a group; the carrier is rated with the
 * group's first check-in and last check-out and the others pay nothing and
 * name it. A period that straddles the date reads each side its own way, and
 * the timesheet agrees with payroll day by day.
 */

beforeEach(function () {
    Carbon::setTestNow(Carbon::parse('2027-01-20 10:00', 'Africa/Addis_Ababa'));
});

afterEach(fn () => Carbon::setTestNow());

function dayAt(string $day, string $time): Carbon
{
    return Carbon::parse("$day $time", 'Africa/Addis_Ababa')->utc();
}

/** @return array{tenant: Tenant, employee: Employee, s1: Shift} */
function dayWorld(): array
{
    $tenant = createTenant();
    $employee = Employee::factory()->create(['tenant_id' => $tenant->id, 'hire_date' => '2025-01-01', 'salary_cents' => 1_000_000]);
    $s1 = Shift::factory()->default()->create(['tenant_id' => $tenant->id]);

    return ['tenant' => $tenant, 'employee' => $employee, 's1' => $s1];
}

function dayRecord(Tenant $tenant, Employee $employee, ?Shift $shift, string $day, string $in, string $out, AttendanceSource $source = AttendanceSource::WEB): AttendanceRecord
{
    return AttendanceRecord::factory()->create([
        'tenant_id' => $tenant->id,
        'employee_id' => $employee->id,
        'shift_id' => $shift?->id,
        'date' => $day,
        'check_in' => dayAt($day, $in),
        'check_out' => dayAt($day, $out),
        'status' => AttendanceStatus::PRESENT,
        'source' => $source,
    ]);
}

/** @return array<string, mixed> */
function dayTally(Tenant $tenant, Employee $employee, string $from, string $to): array
{
    $records = AttendanceRecord::query()->where('employee_id', $employee->id)->with('shift')->orderBy('id')->get();
    $start = Carbon::parse($from);
    $end = Carbon::parse($to);

    return app(PeriodOvertime::class)->tally(
        $records, [], [], WorkingWeek::of($tenant), $start, $end, app(StatutoryRules::class)->for($tenant, $start),
    );
}

it('rates the carrier of a group with the group span, and the other record pays nothing and names it', function () {
    ['tenant' => $tenant, 'employee' => $employee, 's1' => $s1] = dayWorld();
    $live = dayRecord($tenant, $employee, $s1, '2027-01-13', '08:30', '17:30');
    $tail = dayRecord($tenant, $employee, $s1, '2027-01-13', '17:00', '20:00', AttendanceSource::MANUAL);

    $tally = dayTally($tenant, $employee, '2027-01-13', '2027-01-13');

    expect($tally['buckets']['normal'])->toBe(150)
        ->and($tally['by_day'])->toBe(['2027-01-13' => 150])
        ->and($tally['skipped'])->toBe([['record' => $tail->public_id, 'kept' => $live->public_id, 'date' => '2027-01-13']]);
});

it('takes as carrier the longest record that has a shift, whatever the longest without one', function () {
    ['tenant' => $tenant, 'employee' => $employee, 's1' => $s1] = dayWorld();
    $noShift = dayRecord($tenant, $employee, null, '2027-01-13', '08:00', '18:00', AttendanceSource::MANUAL);
    $withShift = dayRecord($tenant, $employee, $s1, '2027-01-13', '08:30', '17:30');

    $tally = dayTally($tenant, $employee, '2027-01-13', '2027-01-13');

    expect($tally['skipped'])->toBe([['record' => $noShift->public_id, 'kept' => $withShift->public_id, 'date' => '2027-01-13']])
        ->and($tally['buckets']['normal'])->toBe(30);
});

it('breaks a tie on span by the earliest check-in, then the lowest id', function () {
    ['tenant' => $tenant, 'employee' => $employee, 's1' => $s1] = dayWorld();
    $later = dayRecord($tenant, $employee, $s1, '2027-01-13', '09:00', '18:00');
    $earlier = dayRecord($tenant, $employee, $s1, '2027-01-13', '08:30', '17:30');

    $tally = dayTally($tenant, $employee, '2027-01-13', '2027-01-13');

    expect($tally['skipped'])->toBe([['record' => $later->public_id, 'kept' => $earlier->public_id, 'date' => '2027-01-13']]);
});

it('pays a chain of three once, from its first check-in to its last check-out', function () {
    ['tenant' => $tenant, 'employee' => $employee, 's1' => $s1] = dayWorld();
    $a = dayRecord($tenant, $employee, $s1, '2027-01-13', '08:30', '12:00');
    $b = dayRecord($tenant, $employee, $s1, '2027-01-13', '11:30', '18:00', AttendanceSource::MANUAL);
    $c = dayRecord($tenant, $employee, $s1, '2027-01-13', '17:45', '20:00', AttendanceSource::MANUAL);

    $tally = dayTally($tenant, $employee, '2027-01-13', '2027-01-13');

    expect($tally['buckets']['normal'])->toBe(150)
        ->and(collect($tally['skipped'])->pluck('kept')->unique()->all())->toBe([$b->public_id])
        ->and(collect($tally['skipped'])->pluck('record')->sort()->values()->all())->toBe(collect([$a->public_id, $c->public_id])->sort()->values()->all());
});

it('reads the same overlap the old way on a work date before 2027-01-01', function () {
    ['tenant' => $tenant, 'employee' => $employee, 's1' => $s1] = dayWorld();
    $live = dayRecord($tenant, $employee, $s1, '2026-12-30', '08:30', '17:30');
    $tail = dayRecord($tenant, $employee, $s1, '2026-12-30', '17:00', '20:00', AttendanceSource::MANUAL);

    $tally = dayTally($tenant, $employee, '2026-12-30', '2026-12-30');

    expect($tally['buckets']['normal'])->toBe(0)
        ->and($tally['skipped'])->toBe([['record' => $tail->public_id, 'kept' => $live->public_id, 'date' => '2026-12-30']]);
});

it('reads each side of the date its own way in one period, and the timesheet agrees with payroll day by day', function () {
    ['tenant' => $tenant, 'employee' => $employee, 's1' => $s1] = dayWorld();
    // Wednesday 2026-12-30 and Monday 2027-01-04: the same punches on both sides of the date.
    foreach (['2026-12-30', '2027-01-04'] as $day) {
        dayRecord($tenant, $employee, $s1, $day, '08:30', '17:30');
        dayRecord($tenant, $employee, $s1, $day, '17:00', '20:00', AttendanceSource::MANUAL);
    }
    $start = Carbon::parse('2026-12-29');
    $end = Carbon::parse('2027-01-05');
    $rules = app(StatutoryRules::class)->for($tenant, $start);

    $payroll = app(PayrollEngine::class)->gatherOvertimeByType($employee->fresh(), $start, $end, $rules);
    $row = app(TimesheetLedger::class)->build(collect([$employee->fresh()]), $start, $end, $rules, false)['employees'][$employee->id];

    expect($payroll['buckets']['normal'])->toBe(150)
        ->and($payroll['by_day_type'])->toBe(['2027-01-04' => ['normal' => 150]])
        ->and($row['totals']['overtime'])->toBe($payroll['buckets'])
        ->and($row['totals']['overtime_skipped'])->toBe($payroll['skipped'])
        ->and(array_filter($row['cells']['2026-12-30']['overtime']))->toBe([])
        ->and(array_filter($row['cells']['2027-01-04']['overtime']))->toBe(['normal' => 150])
        ->and($row['cells']['2026-12-30']['worked_minutes'])->toBe(480)
        ->and($row['cells']['2027-01-04']['worked_minutes'])->toBe(630)
        ->and($row['check_ok'])->toBeTrue();
});
