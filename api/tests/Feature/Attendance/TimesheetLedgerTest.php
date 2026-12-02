<?php

declare(strict_types=1);

use App\Enums\AttendanceStatus;
use App\Enums\ConflictResolutionStatus;
use App\Enums\ConflictType;
use App\Enums\ExpectedDay;
use App\Enums\LeaveStatus;
use App\Enums\TimesheetCode;
use App\Models\AttendanceConflict;
use App\Models\AttendanceRecord;
use App\Models\Branch;
use App\Models\Employee;
use App\Models\Holiday;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\PayrollEntry;
use App\Models\PayrollRun;
use App\Models\Shift;
use App\Models\ShiftAssignment;
use App\Models\ShiftRotation;
use App\Models\ShiftRotationStep;
use App\Models\Tenant;
use App\Services\Attendance\AttendanceEngine;
use App\Services\Attendance\TimesheetLedger;
use App\Services\CurrentTenant;
use App\Services\Payroll\PayrollEngine;
use App\Services\Payroll\PayrollPeriodLock;
use App\Services\Payroll\StatutoryRules;
use Carbon\Carbon;

/*
 * The monthly timesheet's ledger must say what payroll pays. These pin the two
 * to each other, and the cell codes to the rules that decide them.
 *
 * The fortnight used throughout: Monday 2026-10-12 to Sunday 2026-10-25, with
 * "now" on Friday 2026-10-23 at 10:00 in Addis Ababa, so yesterday is the 22nd.
 *
 *   Mon 12  present                       Mon 19  check-in only, no check-out
 *   Tue 13  late (09:10)                  Tue 20  nothing: an absence
 *   Wed 14  left early (16:00)            Wed 21  worked to 20:00: overtime
 *   Thu 15  public holiday                Thu 22  sick leave
 *   Fri 16  annual leave                  Fri 23  today, nothing yet: pending
 *   Sat 17  rest day, worked 3 hours      Sat 24, Sun 25  rest days
 */

beforeEach(function () {
    Carbon::setTestNow(Carbon::parse('2026-10-23 10:00', 'Africa/Addis_Ababa'));
});

afterEach(fn () => Carbon::setTestNow());

const TL_FROM = '2026-10-12';
const TL_TO = '2026-10-25';

function tlAt(string $day, string $time): Carbon
{
    return Carbon::parse("$day $time", 'Africa/Addis_Ababa')->utc();
}

function tlRecord(Tenant $tenant, Employee $employee, Shift $shift, string $day, ?string $in, ?string $out, AttendanceStatus $status = AttendanceStatus::PRESENT): AttendanceRecord
{
    return AttendanceRecord::factory()->create([
        'tenant_id' => $tenant->id,
        'employee_id' => $employee->id,
        'shift_id' => $shift->id,
        'date' => $day,
        'check_in' => $in === null ? null : tlAt($day, $in),
        'check_out' => $out === null ? null : tlAt($day, $out),
        'status' => $status,
    ]);
}

function tlLeave(Tenant $tenant, Employee $employee, LeaveType $type, string $start, string $end, float $days): LeaveRequest
{
    return LeaveRequest::factory()->approved()->create([
        'tenant_id' => $tenant->id,
        'employee_id' => $employee->id,
        'leave_type_id' => $type->id,
        'start_date' => $start,
        'end_date' => $end,
        'days' => $days,
        'status' => LeaveStatus::APPROVED,
    ]);
}

/** @return array{tenant: Tenant, employee: Employee, shift: Shift} */
function tlFortnight(): array
{
    $tenant = createTenant();
    $employee = Employee::factory()->create(['tenant_id' => $tenant->id, 'hire_date' => '2025-01-01', 'salary_cents' => 1_000_000]);
    $shift = Shift::factory()->default()->create(['tenant_id' => $tenant->id]); // 08:30-17:30, 60 min break, grace 15

    Holiday::factory()->create(['tenant_id' => $tenant->id, 'date' => '2026-10-15', 'branch_id' => null, 'is_active' => true, 'recurring' => false]);

    tlRecord($tenant, $employee, $shift, '2026-10-12', '08:25', '17:35');
    tlRecord($tenant, $employee, $shift, '2026-10-13', '09:10', '17:30', AttendanceStatus::LATE);
    tlRecord($tenant, $employee, $shift, '2026-10-14', '08:30', '16:00', AttendanceStatus::EARLY_LEAVE);
    tlRecord($tenant, $employee, $shift, '2026-10-17', '09:00', '12:00');
    tlRecord($tenant, $employee, $shift, '2026-10-19', '08:30', null, AttendanceStatus::PENDING);
    tlRecord($tenant, $employee, $shift, '2026-10-21', '08:30', '20:00');

    $annual = LeaveType::factory()->create(['tenant_id' => $tenant->id, 'code' => 'annual']);
    $sick = LeaveType::factory()->sick()->create(['tenant_id' => $tenant->id, 'follows_art85' => true]);
    tlLeave($tenant, $employee, $annual, '2026-10-16', '2026-10-16', 1);
    tlLeave($tenant, $employee, $sick, '2026-10-22', '2026-10-22', 1);

    return compact('tenant', 'employee', 'shift');
}

function tlLedger(Tenant $tenant, $employees, bool $withPay = true): array
{
    $rules = app(StatutoryRules::class)->for($tenant, Carbon::parse(TL_FROM));

    return app(TimesheetLedger::class)->build(collect($employees), Carbon::parse(TL_FROM), Carbon::parse(TL_TO), $rules, $withPay);
}

function tlBuild(Tenant $tenant, $employees, string $from, string $to): array
{
    $rules = app(StatutoryRules::class)->for($tenant, Carbon::parse($from));

    return app(TimesheetLedger::class)->build(collect($employees), Carbon::parse($from), Carbon::parse($to), $rules, false);
}

function tlRow(array $ledger, Employee $employee): array
{
    return $ledger['employees'][$employee->id];
}

// ── The codes ──

it('reads each day as the rules that decide it do', function () {
    ['tenant' => $tenant, 'employee' => $employee] = tlFortnight();

    $cells = tlRow(tlLedger($tenant, [$employee], withPay: false), $employee)['cells'];
    $codes = array_map(fn (array $cell): ?string => $cell['code']?->short(), $cells);

    expect($codes)->toBe([
        '2026-10-12' => 'P',
        '2026-10-13' => 'L',
        '2026-10-14' => 'E',
        '2026-10-15' => 'H',
        '2026-10-16' => 'AL',
        '2026-10-17' => 'R',
        '2026-10-18' => 'R',
        '2026-10-19' => 'M',
        '2026-10-20' => 'A',
        '2026-10-21' => 'P',
        '2026-10-22' => 'SL',
        '2026-10-23' => null,
        '2026-10-24' => 'R',
        '2026-10-25' => 'R',
    ]);
});

it('counts a late day by its minutes and an early day by its own', function () {
    ['tenant' => $tenant, 'employee' => $employee] = tlFortnight();

    $row = tlRow(tlLedger($tenant, [$employee], withPay: false), $employee);

    expect($row['cells']['2026-10-13']['late_minutes'])->toBe(40)
        ->and($row['cells']['2026-10-14']['early_minutes'])->toBe(90)
        ->and($row['totals']['late_days'])->toBe(1)
        ->and($row['totals']['late_minutes'])->toBe(40)
        ->and($row['totals']['early_days'])->toBe(1)
        ->and($row['totals']['early_minutes'])->toBe(90);
});

it('does not rate a punch on a rest day late or early, and carries its overtime in the cell', function () {
    ['tenant' => $tenant, 'employee' => $employee] = tlFortnight();

    $cells = tlRow(tlLedger($tenant, [$employee], withPay: false), $employee)['cells'];
    $saturday = $cells['2026-10-17'];

    expect($saturday['code'])->toBe(TimesheetCode::REST_DAY)
        ->and($saturday['worked'])->toBeTrue()
        ->and($saturday['late_minutes'])->toBe(0)
        ->and($saturday['overtime'])->toBe(['rest_day' => 180]);

    // AR-STATUS-08, AR-MIN-06: on a day off no cell is late or early, with a record (Saturday
    // the 17th), without one (Sunday the 18th) or on a public holiday (Thursday the 15th).
    foreach (['2026-10-15', '2026-10-17', '2026-10-18'] as $day) {
        expect($cells[$day]['late'])->toBeFalse($day)
            ->and($cells[$day]['early'])->toBeFalse($day)
            ->and($cells[$day]['late_minutes'])->toBe(0, $day)
            ->and($cells[$day]['early_minutes'])->toBe(0, $day);
    }
});

it('measures a shift\'s scheduled minutes the way worked minutes are measured', function () {
    ['tenant' => $tenant, 'employee' => $employee, 'shift' => $shift] = tlFortnight();

    $row = tlRow(tlLedger($tenant, [$employee], withPay: false), $employee);

    // 08:30-17:30 less the 60 minute break.
    expect($shift->scheduledMinutesOn('2026-10-12', 'Africa/Addis_Ababa'))->toBe(480)
        ->and($row['cells']['2026-10-12']['scheduled_minutes'])->toBe(480)
        ->and($row['cells']['2026-10-15']['scheduled_minutes'])->toBe(0) // a holiday schedules nothing
        ->and($row['cells']['2026-10-12']['worked_minutes'])->toBe(550 - 60)
        // AR-SPLIT-01, AR-ABS-01: seven workdays in the fortnight, 480 minutes each.
        ->and($row['totals']['scheduled_days'])->toBe(7)
        ->and($row['totals']['scheduled_minutes'])->toBe(7 * 480);
});

it('totals one workday\'s scheduled minutes as the shift schedules them (AR-SPLIT-01)', function () {
    $tenant = createTenant();
    $employee = Employee::factory()->create(['tenant_id' => $tenant->id, 'hire_date' => '2025-01-01']);
    $shift = Shift::factory()->default()->create(['tenant_id' => $tenant->id]);
    tlRecord($tenant, $employee, $shift, '2026-10-13', '08:30', '17:30');

    $totals = tlRow(tlBuild($tenant, [$employee], '2026-10-13', '2026-10-13'), $employee)['totals'];

    // 08:30 to 17:30 less the 60 minute break, worked in full.
    expect($totals['scheduled_days'])->toBe(1)
        ->and($totals['scheduled_minutes'])->toBe(480)
        ->and($totals['worked_minutes'])->toBe(480);
});

it('names leave by the type\'s own fields, and a single part-day request as a half day', function () {
    expect(TimesheetCode::forLeave('leave', false, 'annual', false))->toBe(TimesheetCode::ANNUAL_LEAVE)
        ->and(TimesheetCode::forLeave('leave', true, 'sick', false))->toBe(TimesheetCode::SICK_LEAVE)
        ->and(TimesheetCode::forLeave('leave', false, 'maternity', false))->toBe(TimesheetCode::MATERNITY_LEAVE)
        ->and(TimesheetCode::forLeave('duty', false, 'official_duty', false))->toBe(TimesheetCode::FIELD_DUTY)
        ->and(TimesheetCode::forLeave('leave', false, 'unpaid', false))->toBe(TimesheetCode::OTHER_LEAVE)
        ->and(TimesheetCode::forLeave('leave', false, 'annual', true))->toBe(TimesheetCode::HALF_DAY_LEAVE);

    $tenant = createTenant();
    $employee = Employee::factory()->create(['tenant_id' => $tenant->id, 'hire_date' => '2025-01-01']);
    Shift::factory()->default()->create(['tenant_id' => $tenant->id]);
    $annual = LeaveType::factory()->create(['tenant_id' => $tenant->id, 'code' => 'annual']);
    $duty = LeaveType::factory()->create(['tenant_id' => $tenant->id, 'code' => 'official_duty', 'kind' => 'duty']);
    tlLeave($tenant, $employee, $annual, '2026-10-13', '2026-10-13', 0.5);
    tlLeave($tenant, $employee, $duty, '2026-10-14', '2026-10-14', 1);

    $cells = tlRow(tlLedger($tenant, [$employee], withPay: false), $employee)['cells'];

    expect($cells['2026-10-13']['code'])->toBe(TimesheetCode::HALF_DAY_LEAVE)
        ->and($cells['2026-10-14']['code'])->toBe(TimesheetCode::FIELD_DUTY);
});

it('shows days before hire as not employed', function () {
    $tenant = createTenant();
    $employee = Employee::factory()->create(['tenant_id' => $tenant->id, 'hire_date' => '2026-10-14']);

    $cells = tlRow(tlLedger($tenant, [$employee], withPay: false), $employee)['cells'];

    expect($cells['2026-10-12']['code'])->toBe(TimesheetCode::NOT_EMPLOYED)
        ->and($cells['2026-10-12']['kind'])->toBe(ExpectedDay::NOT_EMPLOYED);
});

it('counts the days employed from the hire date to the end of the period, both included (AR-ABS-01, PYR-PRO-01)', function () {
    $tenant = createTenant();
    $employee = Employee::factory()->create(['tenant_id' => $tenant->id, 'hire_date' => '2026-10-14']);

    $totals = tlRow(tlLedger($tenant, [$employee], withPay: false), $employee)['totals'];

    // 2026-10-12 and 2026-10-13 are before the hire date; 2026-10-14 to 2026-10-25 is 12 days.
    expect($totals['not_employed_days'])->toBe(2)
        ->and($totals['employed_days'])->toBe(12);
});

it('calls nobody absent in an organisation that recorded no attendance at all', function () {
    $tenant = createTenant();
    $employee = Employee::factory()->create(['tenant_id' => $tenant->id, 'hire_date' => '2025-01-01']);

    $row = tlRow(tlLedger($tenant, [$employee], withPay: false), $employee);

    expect($row['totals']['absent_days'])->toBe(0)
        ->and($row['totals']['pending_days'])->toBe($row['totals']['scheduled_days'])
        ->and($row['check_ok'])->toBeTrue();
});

// ── The row adds up ──

it('passes its own consistency check over a fortnight with leave, a holiday, a rest-day punch and a missing punch', function () {
    ['tenant' => $tenant, 'employee' => $employee] = tlFortnight();

    $totals = tlRow(tlLedger($tenant, [$employee], withPay: false), $employee)['totals'];

    expect($totals['scheduled_days'])->toBe(7)
        ->and($totals['present_days'])->toBe(5) // Mon, Tue, Wed, the open Monday, Wed 21
        ->and($totals['missing_days'])->toBe(1)
        ->and($totals['absent_days'])->toBe(1)
        ->and($totals['pending_days'])->toBe(1) // today
        ->and($totals['leave_days'])->toBe(2)
        ->and($totals['leave_by_code'])->toBe(['annual_leave' => 1, 'sick_leave' => 1])
        ->and($totals['holiday_days'])->toBe(1)
        ->and($totals['rest_days'])->toBe(4)
        ->and(tlRow(tlLedger($tenant, [$employee], withPay: false), $employee)['check_ok'])->toBeTrue();
});

// ── What payroll pays ──

it('totals the same overtime, unpaid leave and sick days that payroll reads, and the same absences', function () {
    ['tenant' => $tenant, 'employee' => $employee] = tlFortnight();
    $unpaid = LeaveType::factory()->create(['tenant_id' => $tenant->id, 'code' => 'unpaid', 'is_paid' => false]);
    tlLeave($tenant, $employee, $unpaid, '2026-10-20', '2026-10-20', 1);

    $from = Carbon::parse(TL_FROM);
    $to = Carbon::parse(TL_TO);
    $rules = app(StatutoryRules::class)->for($tenant, $from);
    $payroll = app(PayrollEngine::class);

    $figures = $payroll->attendanceFigures($employee, $from, $to, $rules, false);
    $totals = tlRow(tlLedger($tenant, [$employee]), $employee)['totals'];

    expect($totals['overtime'])->toBe($figures['overtime'])
        ->and($totals['unpaid_leave_days'])->toBe($figures['unpaid_leave_days'])
        ->and($totals['sick_half_days'])->toBe($figures['sick_half_days'])
        ->and($totals['sick_unpaid_days'])->toBe($figures['sick_unpaid_days'])
        ->and($totals['sick_probation_days'])->toBe($figures['sick_probation_days'])
        ->and($totals['overtime']['rest_day'])->toBe(180)
        ->and($totals['overtime']['normal'])->toBe(155) // Wed 21 to 20:00 (150) and Mon 12 five minutes past 17:30
        ->and($totals['unpaid_leave_days'])->toBe(1.0);

    // Leave moved the 20th from absent to leave, in payroll's absence list and the ledger's alike.
    expect($payroll->unexplainedAbsencesFor(collect([$employee]), $from, $to)[$employee->id] ?? [])->toBe([]);
});

it('lists the same absent days as payroll\'s unexplained absences', function () {
    ['tenant' => $tenant, 'employee' => $employee] = tlFortnight();

    $from = Carbon::parse(TL_FROM);
    $to = Carbon::parse(TL_TO);
    $absentByPayroll = app(PayrollEngine::class)->unexplainedAbsencesFor(collect([$employee]), $from, $to)[$employee->id] ?? [];

    $row = tlRow(tlLedger($tenant, [$employee], withPay: false), $employee);
    $absentByLedger = array_keys(array_filter($row['cells'], fn (array $cell): bool => $cell['code'] === TimesheetCode::ABSENT));

    expect($absentByLedger)->toBe($absentByPayroll)->toBe(['2026-10-20']);
});

it('reads the same days as closed that the period lock refuses edits on', function () {
    ['tenant' => $tenant, 'employee' => $employee] = tlFortnight();

    $run = PayrollRun::factory()->create([
        'tenant_id' => $tenant->id,
        'period_start' => '2026-10-12',
        'period_end' => '2026-10-18',
        'status' => 'approved',
    ]);
    PayrollEntry::factory()->create(['tenant_id' => $tenant->id, 'payroll_run_id' => $run->id, 'employee_id' => $employee->id]);

    $row = tlRow(tlLedger($tenant, [$employee], withPay: false), $employee);
    $lock = app(PayrollPeriodLock::class);

    foreach ($row['cells'] as $day => $cell) {
        expect($cell['locked'])->toBe($lock->isClosed($employee->id, $day), $day);
    }
    expect($row['totals']['locked_days'])->toBe(7);
});

// ── Whose rows ──

it('shows only the employees it is given, and another organisation\'s rows never appear', function () {
    ['tenant' => $tenant, 'employee' => $employee] = tlFortnight();

    $other = Tenant::factory()->create();
    app(CurrentTenant::class)->set($other);
    $stranger = Employee::factory()->create(['tenant_id' => $other->id, 'hire_date' => '2025-01-01']);
    $otherShift = Shift::factory()->default()->create(['tenant_id' => $other->id]);
    tlRecord($other, $stranger, $otherShift, '2026-10-12', '08:30', '17:30');

    app(CurrentTenant::class)->set($tenant);
    $ledger = tlLedger($tenant, [$employee], withPay: false);

    expect(array_keys($ledger['employees']))->toBe([$employee->id])
        ->and($ledger['employees'][$employee->id]['cells']['2026-10-12']['records'])->toHaveCount(1);
});

// ── The days that are easy to get wrong ──

it('dates a night shift, and its overtime, to the day it started', function () {
    $tenant = createTenant();
    $employee = Employee::factory()->create(['tenant_id' => $tenant->id, 'hire_date' => '2025-01-01']);
    $night = Shift::factory()->default()->nightShift()->create(['tenant_id' => $tenant->id, 'working_days' => '1,2,3,4,5,6,7', 'break_minutes' => 0]);

    AttendanceRecord::factory()->create([
        'tenant_id' => $tenant->id,
        'employee_id' => $employee->id,
        'shift_id' => $night->id,
        'date' => '2026-10-13',
        'check_in' => tlAt('2026-10-13', '21:58'),
        'check_out' => tlAt('2026-10-14', '06:30'),
        'status' => AttendanceStatus::PRESENT,
    ]);

    $cells = tlRow(tlLedger($tenant, [$employee], withPay: false), $employee)['cells'];

    expect($cells['2026-10-13']['code'])->toBe(TimesheetCode::PRESENT)
        ->and($cells['2026-10-13']['records'])->toHaveCount(1)
        ->and($cells['2026-10-14']['records'])->toBe([])
        ->and($cells['2026-10-13']['scheduled_minutes'])->toBe(480)
        ->and($cells['2026-10-13']['overtime'])->toBe(['normal' => 30]);
});

it('marks a day closed by auto check-out as still to fix until someone settles it', function () {
    $tenant = createTenant();
    $employee = Employee::factory()->create(['tenant_id' => $tenant->id, 'hire_date' => '2025-01-01']);
    $shift = Shift::factory()->default()->create(['tenant_id' => $tenant->id]);

    $record = tlRecord($tenant, $employee, $shift, '2026-10-13', '08:30', '17:30');
    $record->update(['metadata' => ['auto_checkout' => true]]);

    $cell = tlRow(tlLedger($tenant, [$employee], withPay: false), $employee)['cells']['2026-10-13'];

    expect($cell['code'])->toBe(TimesheetCode::MISSING_PUNCH)
        ->and($cell['exception'])->toBe(['type' => 'auto_checkout', 'state' => 'open']);
});

it('reads a period across Pagume and the Ethiopian new year without losing a day', function () {
    // Pagume 2018 E.C. runs 2026-09-06 to 2026-09-10; Meskerem 1, 2019 is 2026-09-11.
    $tenant = createTenant();
    $employee = Employee::factory()->create(['tenant_id' => $tenant->id, 'hire_date' => '2025-01-01']);
    $shift = Shift::factory()->default()->create(['tenant_id' => $tenant->id]);
    Holiday::factory()->create(['tenant_id' => $tenant->id, 'date' => '2026-09-11', 'name' => 'Enkutatash', 'branch_id' => null, 'is_active' => true, 'recurring' => false]);
    foreach (['2026-09-07', '2026-09-08', '2026-09-09', '2026-09-10', '2026-09-14'] as $day) {
        tlRecord($tenant, $employee, $shift, $day, '08:30', '17:30');
    }

    $rules = app(StatutoryRules::class)->for($tenant, Carbon::parse('2026-09-06'));
    $ledger = app(TimesheetLedger::class)->build(collect([$employee]), Carbon::parse('2026-09-06'), Carbon::parse('2026-09-15'), $rules, false);
    $row = $ledger['employees'][$employee->id];

    expect($ledger['days'])->toHaveCount(10)
        ->and($row['check_ok'])->toBeTrue()
        ->and($row['totals']['present_days'])->toBe(5)
        ->and($row['cells']['2026-09-11']['code'])->toBe(TimesheetCode::HOLIDAY)
        ->and($row['cells']['2026-09-10']['kind'])->toBe(ExpectedDay::WORKDAY);
});

// ── What the review found ──

it('counts the hours of a shift recorded twice once, and still lists both records', function () {
    $tenant = createTenant();
    $employee = Employee::factory()->create(['tenant_id' => $tenant->id, 'hire_date' => '2025-01-01']);
    $shift = Shift::factory()->default()->create(['tenant_id' => $tenant->id]);

    // A device punch and a phone punch of the same morning, neither voided.
    $first = tlRecord($tenant, $employee, $shift, '2026-10-13', '08:30', '18:00');
    $second = tlRecord($tenant, $employee, $shift, '2026-10-13', '08:31', '17:59');

    $row = tlRow(tlLedger($tenant, [$employee], withPay: false), $employee);
    $cell = $row['cells']['2026-10-13'];

    expect($cell['records'])->toEqualCanonicalizing([$first->public_id, $second->public_id])
        ->and($cell['worked_minutes'])->toBe(570 - 60) // the longer record: 08:30-18:00 less the break
        ->and($cell['overtime'])->toBe(['normal' => 30])
        ->and($row['totals']['present_days'])->toBe(1)
        ->and($row['check_ok'])->toBeTrue()
        // AR-OT-07: the longer record pays; the other is listed as passed over.
        ->and($row['totals']['overtime_skipped'])->toBe([
            ['record' => $second->public_id, 'kept' => $first->public_id, 'date' => '2026-10-13'],
        ]);
});

it('counts a late day that is also a missing punch as both, and as one present day', function () {
    $tenant = createTenant();
    $employee = Employee::factory()->create(['tenant_id' => $tenant->id, 'hire_date' => '2025-01-01']);
    $shift = Shift::factory()->default()->create(['tenant_id' => $tenant->id]);
    $record = tlRecord($tenant, $employee, $shift, '2026-10-13', '09:10', '17:30', AttendanceStatus::LATE);
    $record->update(['metadata' => ['auto_checkout' => true]]);

    $row = tlRow(tlLedger($tenant, [$employee], withPay: false), $employee);

    // One letter in the grid, two flags in the totals: late, early and missing
    // are reasons about a present day, not a partition of the days.
    expect($row['cells']['2026-10-13']['code'])->toBe(TimesheetCode::MISSING_PUNCH)
        ->and($row['totals']['present_days'])->toBe(1)
        ->and($row['totals']['missing_days'])->toBe(1)
        ->and($row['totals']['late_days'])->toBe(1)
        ->and($row['totals']['late_minutes'])->toBe(40);
});

it('shows the lateness payroll will deduct apart from the lateness observed', function () {
    ['tenant' => $tenant, 'employee' => $employee] = tlFortnight();

    // An approved lateness correction decided 25 of the 40 observed minutes.
    AttendanceRecord::query()->where('employee_id', $employee->id)->whereDate('date', '2026-10-13')
        ->firstOrFail()->update(['metadata' => ['pay_deduct_minutes' => 25, 'lateness_correction_id' => 'corr-1']]);

    $from = Carbon::parse(TL_FROM);
    $to = Carbon::parse(TL_TO);
    $rules = app(StatutoryRules::class)->for($tenant, $from);
    $totals = tlRow(tlLedger($tenant, [$employee], withPay: false), $employee)['totals'];

    expect($totals['late_minutes'])->toBe(40)
        ->and($totals['lateness_deduct_minutes'])->toBe(25)
        ->and($totals['lateness_corrections'])->toBe(['corr-1'])
        ->and($totals['lateness_deduct_minutes'])->toBe(
            app(PayrollEngine::class)->attendanceFigures($employee, $from, $to, $rules, true)['lateness_minutes'],
        );
});

it('fails its check when a total disagrees with the records, so a green row means something', function () {
    ['tenant' => $tenant, 'employee' => $employee] = tlFortnight();
    $row = tlRow(tlLedger($tenant, [$employee], withPay: false), $employee);
    expect($row['check_ok'])->toBeTrue();

    $consistent = new ReflectionMethod(TimesheetLedger::class, 'consistent');
    $kinds = [];
    foreach (array_keys($row['cells']) as $day) {
        $kinds[$day][$employee->id] = $row['cells'][$day]['kind'];
    }
    $recordsByDay = AttendanceRecord::query()->with('shift')->where('employee_id', $employee->id)->get()
        ->groupBy(fn (AttendanceRecord $r): string => $r->date->format('Y-m-d'));
    $tally = ['buckets' => $row['totals']['overtime']];
    $ledger = app(TimesheetLedger::class);

    $call = fn (array $totals) => $consistent->invoke($ledger, $row['cells'], $totals, $tally, $kinds, $employee->id, $recordsByDay, []);

    expect($call($row['totals']))->toBeTrue()
        ->and($call([...$row['totals'], 'present_days' => $row['totals']['present_days'] + 1]))->toBeFalse()
        ->and($call([...$row['totals'], 'worked_minutes' => $row['totals']['worked_minutes'] + 1]))->toBeFalse()
        ->and($call([...$row['totals'], 'scheduled_days' => $row['totals']['scheduled_days'] - 1]))->toBeFalse();
});

it('takes the leave that started first when two requests cover one day', function () {
    $tenant = createTenant();
    $employee = Employee::factory()->create(['tenant_id' => $tenant->id, 'hire_date' => '2025-01-01']);
    Shift::factory()->default()->create(['tenant_id' => $tenant->id]);
    $annual = LeaveType::factory()->create(['tenant_id' => $tenant->id, 'code' => 'annual']);
    $other = LeaveType::factory()->create(['tenant_id' => $tenant->id, 'code' => 'study']);
    tlLeave($tenant, $employee, $other, '2026-10-14', '2026-10-14', 0.5);
    tlLeave($tenant, $employee, $annual, '2026-10-13', '2026-10-15', 3);

    $cells = tlRow(tlLedger($tenant, [$employee], withPay: false), $employee)['cells'];

    expect($cells['2026-10-13']['code'])->toBe(TimesheetCode::ANNUAL_LEAVE)
        ->and($cells['2026-10-14']['code'])->toBe(TimesheetCode::ANNUAL_LEAVE);
});

// ── What a mutation run showed no test pinned ──

it('counts each workday of an approved request as a leave day under its code (AR-ABS-01)', function () {
    $tenant = createTenant();
    $employee = Employee::factory()->create(['tenant_id' => $tenant->id, 'hire_date' => '2025-01-01']);
    Shift::factory()->default()->create(['tenant_id' => $tenant->id]);
    $annual = LeaveType::factory()->create(['tenant_id' => $tenant->id, 'code' => 'annual']);
    tlLeave($tenant, $employee, $annual, '2026-10-12', '2026-10-13', 2);

    $totals = tlRow(tlLedger($tenant, [$employee], withPay: false), $employee)['totals'];

    expect($totals['leave_days'])->toBe(2)
        ->and($totals['leave_by_code'])->toBe(['annual_leave' => 2]);
});

it('gives a person with no branch the national holidays only, beside a person in branch 1 (AR-ABS-03, AR-OT-01, AR-OT-11)', function () {
    $tenant = createTenant();
    // Branch id 1 is forced: the key the ledger gives "no branch" must be able to collide with a real
    // branch, and an auto-increment id is not 1 on every database.
    $branch = Branch::factory()->create(['tenant_id' => $tenant->id, 'id' => 1]);
    Holiday::factory()->create(['tenant_id' => $tenant->id, 'branch_id' => $branch->id, 'date' => '2026-10-14', 'is_active' => true, 'recurring' => false]);
    $shift = Shift::factory()->default()->create(['tenant_id' => $tenant->id]); // 08:30-17:30
    $inBranch = Employee::factory()->create(['tenant_id' => $tenant->id, 'branch_id' => $branch->id, 'hire_date' => '2025-01-01']);
    $noBranch = Employee::factory()->create(['tenant_id' => $tenant->id, 'branch_id' => null, 'hire_date' => '2025-01-01']);
    tlRecord($tenant, $noBranch, $shift, '2026-10-14', '08:30', '19:00');

    $ledger = tlLedger($tenant, [$inBranch, $noBranch], withPay: false);
    $cell = tlRow($ledger, $noBranch)['cells']['2026-10-14'];

    // Wednesday the 14th is a holiday in branch 1 only, so a workday for the person with no branch:
    // overtime is the time after 17:30 (AR-OT-01), 90 minutes, not the whole 630 (AR-OT-02, AR-OT-11).
    expect(tlRow($ledger, $inBranch)['cells']['2026-10-14']['kind'])->toBe(ExpectedDay::HOLIDAY)
        ->and($cell['kind'])->toBe(ExpectedDay::WORKDAY)
        ->and($cell['overtime'])->toBe(['normal' => 90])
        ->and(tlRow($ledger, $noBranch)['totals']['overtime']['holiday'])->toBe(0)
        ->and(tlRow($ledger, $noBranch)['totals']['overtime']['normal'])->toBe(90);
});

it('pays work on a rotation\'s rest day as rest day overtime (AR-SHIFT-03, AR-OT-02, AR-OT-12)', function () {
    $tenant = createTenant();
    $employee = Employee::factory()->create(['tenant_id' => $tenant->id, 'hire_date' => '2025-01-01']);
    $shift = Shift::factory()->default()->create(['tenant_id' => $tenant->id]); // works Monday to Friday
    $rotation = ShiftRotation::factory()->create(['tenant_id' => $tenant->id, 'cycle_days' => 3, 'is_active' => true]);
    foreach ([0, 1] as $offset) {
        ShiftRotationStep::factory()->create(['tenant_id' => $tenant->id, 'shift_rotation_id' => $rotation->id, 'day_offset' => $offset, 'shift_id' => $shift->id]);
    }
    // Anchored Monday the 12th: work, work, rest. Wednesday the 14th is the rest day, though the shift works Wednesdays.
    ShiftAssignment::factory()->create([
        'tenant_id' => $tenant->id,
        'shift_id' => null,
        'shift_rotation_id' => $rotation->id,
        'assignable_type' => Employee::class,
        'assignable_id' => $employee->id,
        'effective_from' => '2026-10-12',
        'effective_to' => null,
        'anchor_date' => '2026-10-12',
    ]);
    tlRecord($tenant, $employee, $shift, '2026-10-14', '08:30', '17:30');

    $row = tlRow(tlLedger($tenant, [$employee], withPay: false), $employee);

    // The whole span, 08:30 to 17:30, no break taken off.
    expect($row['cells']['2026-10-14']['kind'])->toBe(ExpectedDay::REST_DAY)
        ->and($row['cells']['2026-10-14']['overtime'])->toBe(['rest_day' => 540])
        ->and($row['totals']['overtime']['rest_day'])->toBe(540)
        ->and($row['totals']['overtime']['normal'])->toBe(0);
});

it('does not call a day with a record that holds no punch attended (AR-ABS-04)', function () {
    ['tenant' => $tenant, 'employee' => $employee, 'shift' => $shift] = tlFortnight();
    tlRecord($tenant, $employee, $shift, '2026-10-20', null, null, AttendanceStatus::PENDING);

    $row = tlRow(tlLedger($tenant, [$employee], withPay: false), $employee);
    $cell = $row['cells']['2026-10-20'];

    expect($cell['code'])->toBe(TimesheetCode::ABSENT)
        ->and($cell['worked'])->toBeFalse()
        ->and($row['totals']['absent_days'])->toBe(1)
        ->and($row['check_ok'])->toBeTrue();
});

it('counts a record with a check-out and no check-in as a punch, so the day is not absent (AR-ABS-04)', function () {
    ['tenant' => $tenant, 'employee' => $employee, 'shift' => $shift] = tlFortnight();
    tlRecord($tenant, $employee, $shift, '2026-10-20', null, '17:30');

    $row = tlRow(tlLedger($tenant, [$employee], withPay: false), $employee);
    $cell = $row['cells']['2026-10-20'];

    expect($cell['code'])->not->toBe(TimesheetCode::ABSENT)
        ->and($cell['worked'])->toBeTrue()
        ->and($row['totals']['absent_days'])->toBe(0)
        ->and($row['check_ok'])->toBeTrue();
});

it('adds no overtime day for a record that was never checked out, as payroll\'s own tally does not', function () {
    ['tenant' => $tenant, 'employee' => $employee] = tlFortnight();

    $from = Carbon::parse(TL_FROM);
    $to = Carbon::parse(TL_TO);
    $rules = app(StatutoryRules::class)->for($tenant, $from);
    $byDay = tlRow(tlLedger($tenant, [$employee], withPay: false), $employee)['totals']['overtime_by_day'];

    // Characterisation, no register rule: the open record of Monday the 19th earns nothing and adds no key.
    expect($byDay)->not->toHaveKey('2026-10-19')
        ->and($byDay)->toBe(app(PayrollEngine::class)->gatherOvertimeByType($employee, $from, $to, $rules)['by_day']);
});

it('returns the days and no rows when it is given no employees', function () {
    $tenant = createTenant();
    $rules = app(StatutoryRules::class)->for($tenant, Carbon::parse(TL_FROM));

    $ledger = app(TimesheetLedger::class)->build(collect(), Carbon::parse(TL_FROM), Carbon::parse(TL_TO), $rules, false);

    expect($ledger['employees'])->toBe([])
        ->and($ledger['days'])->toHaveCount(14)
        ->and($ledger['days'][0])->toBe(TL_FROM)
        ->and($ledger['days'][13])->toBe(TL_TO);
});

it('counts the minutes short of the schedule day by day, an absent day in full and a full day as none', function () {
    $tenant = createTenant();
    $employee = Employee::factory()->create(['tenant_id' => $tenant->id, 'hire_date' => '2025-01-01']);
    $shift = Shift::factory()->default()->create(['tenant_id' => $tenant->id]);
    tlRecord($tenant, $employee, $shift, '2026-10-13', '08:30', '17:30'); // 480 worked of 480
    tlRecord($tenant, $employee, $shift, '2026-10-14', '08:30', '16:30'); // 420 worked of 480
    // Thursday the 15th: no record, a past workday in an organisation that records attendance.

    $totals = tlRow(tlBuild($tenant, [$employee], '2026-10-13', '2026-10-15'), $employee)['totals'];

    // Characterisation, no register rule: short minutes are scheduled less worked per past workday,
    // never negative, and an absent day is short its scheduled minutes in full: 0 + 60 + 480.
    expect($totals['absent_days'])->toBe(1)
        ->and($totals['scheduled_minutes'])->toBe(1440)
        ->and($totals['short_minutes'])->toBe(540);
});

it('counts a day that is late and leaves early as an early day too', function () {
    $tenant = createTenant();
    $employee = Employee::factory()->create(['tenant_id' => $tenant->id, 'hire_date' => '2025-01-01']);
    $shift = Shift::factory()->default()->create(['tenant_id' => $tenant->id, 'grace_minutes' => 0, 'early_departure_minutes' => 0]);
    tlRecord($tenant, $employee, $shift, '2026-10-13', '08:31', '17:29', AttendanceStatus::LATE);

    $row = tlRow(tlBuild($tenant, [$employee], '2026-10-13', '2026-10-13'), $employee);
    $cell = $row['cells']['2026-10-13'];

    // AR-MIN-03, AR-STATUS-04: one late minute and one early minute, the status stays late.
    // Characterisation, no register rule: the same day carries both flags and counts in both totals, its code is L.
    expect($cell['late_minutes'])->toBe(1)
        ->and($cell['early_minutes'])->toBe(1)
        ->and($cell['code'])->toBe(TimesheetCode::LATE)
        ->and($cell['late'])->toBeTrue()
        ->and($cell['early'])->toBeTrue()
        ->and($row['totals']['late_days'])->toBe(1)
        ->and($row['totals']['early_days'])->toBe(1);
});

it('reads a missed punch before a conflict on the same day', function () {
    $tenant = createTenant();
    $employee = Employee::factory()->create(['tenant_id' => $tenant->id, 'hire_date' => '2025-01-01']);
    $shift = Shift::factory()->default()->create(['tenant_id' => $tenant->id]);
    $morning = tlRecord($tenant, $employee, $shift, '2026-10-13', '08:30', '12:00');
    $afternoon = tlRecord($tenant, $employee, $shift, '2026-10-13', '15:45', null, AttendanceStatus::PENDING); // never checked out
    AttendanceConflict::create([
        'tenant_id' => $tenant->id,
        'employee_id' => $employee->id,
        'record_a_id' => $morning->id,
        'record_b_id' => $afternoon->id,
        'conflict_type' => ConflictType::TIME_OVERLAP,
        'resolution' => ConflictResolutionStatus::PENDING,
    ]);

    $row = tlRow(tlBuild($tenant, [$employee], '2026-10-13', '2026-10-13'), $employee);
    $cell = $row['cells']['2026-10-13'];

    // Characterisation, no register rule: the day lists a missed punch and an unresolved conflict;
    // the missed punch outranks the conflict, so the day reads M and counts as a missing day.
    expect($cell['exception']['type'])->toBe('missed_punch')
        ->and($cell['code'])->toBe(TimesheetCode::MISSING_PUNCH)
        ->and($row['totals']['missing_days'])->toBe(1);
});

it('pays work on the default rotation\'s rest day as rest day overtime, for a person with no assignment (AR-SHIFT-02, AR-SHIFT-03, AR-OT-02, AR-OT-12)', function () {
    $tenant = createTenant();
    $employee = Employee::factory()->create(['tenant_id' => $tenant->id, 'hire_date' => '2025-01-01']);
    $shift = Shift::factory()->create(['tenant_id' => $tenant->id, 'start_time' => '08:30', 'end_time' => '17:30']);
    // The organisation's default is a rotation of two days anchored on Tuesday the 13th (AR-SHIFT-08): position 0
    // has the shift, position 1 has no step. Tuesday the 13th is position 0, Wednesday the 14th is position 1.
    $rotation = ShiftRotation::factory()->create([
        'tenant_id' => $tenant->id, 'cycle_days' => 2, 'is_active' => true, 'is_default' => true, 'anchor_date' => '2026-10-13',
    ]);
    ShiftRotationStep::factory()->create([
        'tenant_id' => $tenant->id, 'shift_rotation_id' => $rotation->id, 'day_offset' => 0, 'shift_id' => $shift->id,
    ]);
    // The working day: a record inside the step's shift, ending at its end (AR-OT-01), so no overtime.
    AttendanceRecord::factory()->create([
        'tenant_id' => $tenant->id,
        'employee_id' => $employee->id,
        'shift_id' => null,
        'date' => '2026-10-13',
        'check_in' => tlAt('2026-10-13', '08:30'),
        'check_out' => tlAt('2026-10-13', '17:30'),
        'status' => AttendanceStatus::PRESENT,
    ]);
    // Wednesday the 14th, no shift on the record: the rotation gives none on a rest day.
    AttendanceRecord::factory()->create([
        'tenant_id' => $tenant->id,
        'employee_id' => $employee->id,
        'shift_id' => null,
        'date' => '2026-10-14',
        'check_in' => tlAt('2026-10-14', '08:30'),
        'check_out' => tlAt('2026-10-14', '17:30'),
        'status' => AttendanceStatus::PRESENT,
    ]);

    $row = tlRow(tlLedger($tenant, [$employee], withPay: false), $employee);

    // AR-OT-02: the whole span, 08:30 to 17:30, is overtime. AR-OT-12: all of it rest day overtime.
    // The 13th is a working day on the step's shift and pays no rest day overtime (AR-OT-01).
    expect($row['cells']['2026-10-13']['kind'])->toBe(ExpectedDay::WORKDAY)
        ->and($row['cells']['2026-10-13']['overtime'])->toBe([])
        ->and($row['cells']['2026-10-14']['kind'])->toBe(ExpectedDay::REST_DAY)
        ->and($row['cells']['2026-10-14']['overtime'])->toBe(['rest_day' => 540])
        ->and($row['totals']['overtime']['rest_day'])->toBe(540)
        ->and($row['totals']['overtime']['normal'])->toBe(0);
});

it('reads the midday punches of a split shift, so the cell agrees with the record and payroll (AR-SPLIT-02, AR-SPLIT-04)', function () {
    $tenant = createTenant(['timezone' => 'Africa/Addis_Ababa']);
    $employee = Employee::factory()->create(['tenant_id' => $tenant->id, 'hire_date' => '2025-01-01']);
    $shift = Shift::factory()->create([
        'tenant_id' => $tenant->id,
        'start_time' => '08:00',
        'end_time' => '18:00',
        'split_out_time' => '12:00',
        'split_in_time' => '14:00',
        'break_minutes' => 0,
        'grace_minutes' => 15,
        'working_days' => '1,2,3,4,5',
    ]);
    ShiftAssignment::factory()->create([
        'tenant_id' => $tenant->id,
        'shift_id' => $shift->id,
        'assignable_type' => Employee::class,
        'assignable_id' => $employee->id,
        'effective_from' => '2026-01-01',
    ]);

    $record = tlRecord($tenant, $employee, $shift, '2026-10-13', '08:00', '18:00', AttendanceStatus::LATE);
    $record->update(['metadata' => ['breaks' => [
        ['type' => 'out', 'at' => tlAt('2026-10-13', '12:00')->toIso8601String()],
        ['type' => 'in', 'at' => tlAt('2026-10-13', '14:20')->toIso8601String()],
    ]]]);

    $cell = tlRow(tlBuild($tenant, [$employee], '2026-10-13', '2026-10-13'), $employee)['cells']['2026-10-13'];

    $fresh = AttendanceRecord::query()->with('shift')->findOrFail($record->id);

    expect($cell['worked_minutes'])->toBe(460)
        ->and($cell['late_minutes'])->toBe(20)
        ->and($cell['worked_minutes'])->toBe($fresh->workedMinutes())
        ->and($cell['late_minutes'])->toBe(app(AttendanceEngine::class)->lateMinutes($fresh, 'Africa/Addis_Ababa'));
});
