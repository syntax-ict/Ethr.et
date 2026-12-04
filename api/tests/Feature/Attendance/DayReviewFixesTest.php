<?php

declare(strict_types=1);

use App\Enums\AttendanceSource;
use App\Enums\AttendanceStatus;
use App\Enums\ConflictType;
use App\Enums\CorrectionKind;
use App\Enums\CorrectionStatus;
use App\Enums\UserRole;
use App\Models\AttendanceConflict;
use App\Models\AttendanceCorrection;
use App\Models\AttendanceRecord;
use App\Models\AttendanceSetting;
use App\Models\Employee;
use App\Models\PayrollEntry;
use App\Models\Shift;
use App\Models\Tenant;
use App\Services\Attendance\DayReading;
use App\Services\Attendance\RecordDayShares;
use App\Services\Attendance\TimesheetLedger;
use App\Services\Dashboard\EmployeeDashboardService;
use App\Services\Payroll\AttendanceReconciliation;
use App\Services\Payroll\PayrollEngine;
use App\Services\Payroll\PeriodOvertime;
use App\Services\Payroll\StatutoryRules;
use App\Support\WorkingWeek;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/*
 * The fixes of the independent review of the day reading (F1 to F13, R2b, R3b to
 * R3d, R4b, R6b, R8b, R10b), ruled by the owner through the development session
 * on 2026-12-02; no accountant has signed. Each test names its finding.
 */

beforeEach(function () {
    Carbon::setTestNow(Carbon::parse('2027-01-20 10:00', 'Africa/Addis_Ababa'));
});

afterEach(fn () => Carbon::setTestNow());

function rvwAt(string $day, string $time): Carbon
{
    if (str_starts_with($time, '+1 ')) {
        return Carbon::parse($day.' '.substr($time, 3), 'Africa/Addis_Ababa')->addDay()->utc();
    }

    return Carbon::parse("$day $time", 'Africa/Addis_Ababa')->utc();
}

/** @return array{tenant: Tenant, employee: Employee, s1: Shift} */
function rvwWorld(): array
{
    $tenant = createTenant();
    $employee = Employee::factory()->create(['tenant_id' => $tenant->id, 'hire_date' => '2025-01-01', 'salary_cents' => 1_000_000, 'status' => 'confirmed']);
    $s1 = Shift::factory()->default()->create(['tenant_id' => $tenant->id, 'name' => 'S1']);

    return ['tenant' => $tenant, 'employee' => $employee, 's1' => $s1];
}

function rvwSplit(Tenant $tenant, int $break = 0): Shift
{
    return Shift::factory()->create([
        'tenant_id' => $tenant->id, 'name' => 'SP1', 'start_time' => '08:00', 'end_time' => '18:00',
        'split_out_time' => '12:00', 'split_in_time' => '14:00', 'grace_minutes' => 10,
        'early_departure_minutes' => 15, 'break_minutes' => $break, 'working_days' => '1,2,3,4,5',
    ]);
}

function rvwRecord(Tenant $tenant, Employee $employee, ?Shift $shift, string $day, ?string $in, ?string $out, AttendanceStatus $status = AttendanceStatus::PRESENT, array $extra = []): AttendanceRecord
{
    return AttendanceRecord::factory()->create([
        'tenant_id' => $tenant->id,
        'employee_id' => $employee->id,
        'shift_id' => $shift?->id,
        'date' => $day,
        'check_in' => $in === null ? null : rvwAt($day, $in),
        'check_out' => $out === null ? null : rvwAt($day, $out),
        'status' => $status,
        ...$extra,
    ]);
}

/** @return array<string, mixed> */
function rvwRow(Tenant $tenant, Employee $employee, string $from, ?string $to = null): array
{
    $rules = app(StatutoryRules::class)->for($tenant, Carbon::parse($from));

    return app(TimesheetLedger::class)->build(collect([$employee->fresh()]), Carbon::parse($from), Carbon::parse($to ?? $from), $rules, false)['employees'][$employee->id];
}

/** @return array<string, mixed> */
function rvwCell(Tenant $tenant, Employee $employee, string $day): array
{
    $row = rvwRow($tenant, $employee, $day);

    return $row['cells'][$day] + ['check_ok' => $row['check_ok']];
}

describe('the date itself', function () {
    it('reads 2026-12-31 as before and 2027-01-01 as a day (a boundary that mutating >= to > would break)', function () {
        $reading = app(DayReading::class);

        expect($reading->appliesOn('2026-12-31'))->toBeFalse()
            ->and($reading->appliesOn('2027-01-01'))->toBeTrue()
            ->and($reading->appliesOn('2027-01-02'))->toBeTrue()
            ->and($reading->from())->toBe('2027-01-01');
    });

    it('reads the two sides of the date in the ledger: the same two records, 2026-12-31 per record, 2027-01-01 as a day', function () {
        ['tenant' => $tenant, 'employee' => $employee, 's1' => $s1] = rvwWorld();
        foreach (['2026-12-31', '2027-01-01'] as $day) {
            rvwRecord($tenant, $employee, $s1, $day, '08:30', '10:00', AttendanceStatus::EARLY_LEAVE);
            rvwRecord($tenant, $employee, $s1, $day, '14:00', '17:30', AttendanceStatus::LATE);
        }

        expect(rvwCell($tenant, $employee, '2026-12-31')['worked_minutes'])->toBe(180)
            ->and(rvwCell($tenant, $employee, '2027-01-01')['worked_minutes'])->toBe(300);
    });
});

describe('F1, R3b: a late return is judged with the grace', function () {
    it('reads a return within the grace as on time, with nothing missed', function () {
        ['tenant' => $tenant, 'employee' => $employee] = rvwWorld();
        $sp1 = rvwSplit($tenant);
        rvwRecord($tenant, $employee, $sp1, '2027-01-13', '08:00', '12:00');
        rvwRecord($tenant, $employee, $sp1, '2027-01-13', '14:08', '18:00');

        $cell = rvwCell($tenant, $employee, '2027-01-13');

        expect($cell['late_minutes'])->toBe(0)->and($cell['missed_minutes'])->toBe(0)->and($cell['worked_minutes'])->toBe(472);
    });

    it('reads a return past the grace as late from the second segment\'s start', function () {
        ['tenant' => $tenant, 'employee' => $employee] = rvwWorld();
        $sp1 = rvwSplit($tenant);
        rvwRecord($tenant, $employee, $sp1, '2027-01-13', '08:00', '12:00');
        rvwRecord($tenant, $employee, $sp1, '2027-01-13', '14:30', '18:00', AttendanceStatus::LATE);

        $cell = rvwCell($tenant, $employee, '2027-01-13');

        expect($cell['late_minutes'])->toBe(30)->and($cell['missed_minutes'])->toBe(30);
    });
});

describe('F2, R3c: a recorded absence inside a record is not coverage', function () {
    it('reads the late return of a split day from the break list when a second record exists', function () {
        ['tenant' => $tenant, 'employee' => $employee] = rvwWorld();
        $sp1 = rvwSplit($tenant);
        rvwRecord($tenant, $employee, $sp1, '2027-01-13', '08:00', '18:00', AttendanceStatus::LATE, ['metadata' => ['breaks' => [
            ['type' => 'out', 'at' => rvwAt('2027-01-13', '12:00')->toIso8601String()],
            ['type' => 'in', 'at' => rvwAt('2027-01-13', '14:30')->toIso8601String()],
        ]]]);
        rvwRecord($tenant, $employee, $sp1, '2027-01-13', '18:30', '20:00', AttendanceStatus::PRESENT, ['source' => AttendanceSource::MANUAL]);

        $cell = rvwCell($tenant, $employee, '2027-01-13');

        expect($cell['late_minutes'])->toBe(30)->and($cell['missed_minutes'])->toBe(30)->and($cell['worked_minutes'])->toBe(540);
    });

    it('keeps a lunch absence as coverage on an ordinary shift: a rejoined record reads 485 after the date, as the record alone', function () {
        ['tenant' => $tenant, 'employee' => $employee, 's1' => $s1] = rvwWorld();
        rvwRecord($tenant, $employee, $s1, '2027-01-13', '08:25', '17:30', AttendanceStatus::PRESENT, ['metadata' => ['breaks' => [
            ['type' => 'out', 'at' => rvwAt('2027-01-13', '12:00')->toIso8601String()],
            ['type' => 'in', 'at' => rvwAt('2027-01-13', '15:00')->toIso8601String()],
        ]]]);

        expect(rvwCell($tenant, $employee, '2027-01-13')['worked_minutes'])->toBe(485);
    });

    it('keeps the absence as coverage on an ordinary shift when the day has a second record', function () {
        ['tenant' => $tenant, 'employee' => $employee, 's1' => $s1] = rvwWorld();
        rvwRecord($tenant, $employee, $s1, '2027-01-13', '08:25', '17:30', AttendanceStatus::PRESENT, ['metadata' => ['breaks' => [
            ['type' => 'out', 'at' => rvwAt('2027-01-13', '12:00')->toIso8601String()],
            ['type' => 'in', 'at' => rvwAt('2027-01-13', '15:00')->toIso8601String()],
        ]]]);
        rvwRecord($tenant, $employee, $s1, '2027-01-13', '17:30', '19:00', AttendanceStatus::PRESENT, ['source' => AttendanceSource::MANUAL]);

        expect(rvwCell($tenant, $employee, '2027-01-13')['worked_minutes'])->toBe(575);
    });
});

describe('F12, R3d: the scheduled gap is never a gap for the break', function () {
    it('reads a split shift with a 30 minute break as one record reads it', function () {
        ['tenant' => $tenant, 'employee' => $employee] = rvwWorld();
        $sp = rvwSplit($tenant, 30);
        rvwRecord($tenant, $employee, $sp, '2027-01-13', '08:00', '12:00');
        rvwRecord($tenant, $employee, $sp, '2027-01-13', '14:00', '18:00');

        expect(rvwCell($tenant, $employee, '2027-01-13')['worked_minutes'])->toBe(450);
    });
});

describe('F5, R8b: shares are cut on running totals', function () {
    it('GC-DAYMIN-010: adds the shares up to the day when the punches carry seconds', function () {
        ['tenant' => $tenant, 'employee' => $employee, 's1' => $s1] = rvwWorld();
        $a = rvwRecord($tenant, $employee, $s1, '2027-01-13', '08:30', '10:00');
        $b = rvwRecord($tenant, $employee, $s1, '2027-01-13', '13:00', '17:30');
        DB::table('attendance_records')->where('id', $a->id)->update(['check_in' => rvwAt('2027-01-13', '08:30:40')]);
        DB::table('attendance_records')->where('id', $b->id)->update(['check_out' => rvwAt('2027-01-13', '17:30:50')]);

        $cell = rvwCell($tenant, $employee, '2027-01-13');
        $shares = app(RecordDayShares::class);

        expect($cell['worked_minutes'])->toBe(360)
            ->and($cell['check_ok'])->toBeTrue()
            ->and($shares->of($a->fresh())?->worked)->toBe(89)
            ->and($shares->of($b->fresh())?->worked)->toBe(271);
    });
});

describe('R4b: an open record followed by a later record', function () {
    it('leaves the stretch between them neither worked nor missed', function () {
        ['tenant' => $tenant, 'employee' => $employee, 's1' => $s1] = rvwWorld();
        $open = rvwRecord($tenant, $employee, $s1, '2027-01-13', '08:30', null, AttendanceStatus::PRESENT);
        $later = rvwRecord($tenant, $employee, $s1, '2027-01-13', '13:00', '17:30');

        $cell = rvwCell($tenant, $employee, '2027-01-13');
        $shares = app(RecordDayShares::class);

        expect($cell['worked_minutes'])->toBe(270)
            ->and($cell['late_minutes'])->toBe(0)
            ->and($cell['early_minutes'])->toBe(0)
            ->and($cell['missed_minutes'])->toBe(0)
            ->and($shares->of($open->fresh())?->worked)->toBe(0)
            ->and($shares->of($later->fresh())?->worked)->toBe(270);
    });
});

describe('F6, R6b: a pair whose earlier record is before the date reads as before', function () {
    it('pays the 2026-12-31 night record and the 2027-01-01 entry as main does: the longest pays', function () {
        ['tenant' => $tenant, 'employee' => $employee, 's1' => $s1] = rvwWorld();
        $night = Shift::factory()->create([
            'tenant_id' => $tenant->id, 'name' => 'S5', 'start_time' => '22:00', 'end_time' => '06:00',
            'crosses_midnight' => true, 'working_days' => '1,2,3,4,5',
        ]);
        $live = rvwRecord($tenant, $employee, $night, '2026-12-31', '22:00', '+1 06:30');
        $entry = rvwRecord($tenant, $employee, $s1, '2027-01-01', '06:00', '18:00', AttendanceStatus::PRESENT, ['source' => AttendanceSource::MANUAL]);

        $records = AttendanceRecord::query()->where('employee_id', $employee->id)->with('shift')->orderBy('id')->get();
        $tally = app(PeriodOvertime::class)->tally(
            $records, [], [], WorkingWeek::of($tenant), Carbon::parse('2026-12-28'), Carbon::parse('2027-01-03'), app(StatutoryRules::class)->for($tenant, Carbon::parse('2026-12-28')),
        );

        expect($tally['skipped'])->toBe([['record' => $live->public_id, 'kept' => $entry->public_id, 'date' => '2026-12-31']])
            ->and($tally['clipped'])->toBe([])
            ->and($tally['buckets']['normal'])->toBe(30);
    });
});

describe('F7: every reader looks back one work date for the clip', function () {
    it('reads a Monday entry from a Sunday night record\'s check-out in a period that starts on the Monday', function () {
        ['tenant' => $tenant, 'employee' => $employee] = rvwWorld();
        $night = Shift::factory()->create([
            'tenant_id' => $tenant->id, 'name' => 'S6', 'start_time' => '22:00', 'end_time' => '06:00',
            'crosses_midnight' => true, 'working_days' => '1,2,3,4,5,6,7',
        ]);
        rvwRecord($tenant, $employee, $night, '2027-01-10', '22:00', '+1 06:30');
        $entry = rvwRecord($tenant, $employee, null, '2027-01-11', '06:00', '10:00', AttendanceStatus::PRESENT, ['source' => AttendanceSource::MANUAL]);

        $row = rvwRow($tenant, $employee, '2027-01-11', '2027-01-17');
        $start = Carbon::parse('2027-01-11');
        $payroll = app(PayrollEngine::class)->gatherOvertimeByType($employee->fresh(), $start, Carbon::parse('2027-01-17'), app(StatutoryRules::class)->for($tenant, $start));

        expect($row['cells']['2027-01-11']['worked_minutes'])->toBe(210)
            ->and($row['totals']['overtime_clipped'])->toBe([['record' => $entry->public_id, 'kept' => AttendanceRecord::query()->whereDate('date', '2027-01-10')->value('public_id'), 'date' => '2027-01-11']])
            ->and($payroll['clipped'])->toBe($row['totals']['overtime_clipped'])
            ->and($payroll['by_day'])->not->toHaveKey('2027-01-10')
            ->and(array_keys($row['cells']))->not->toContain('2027-01-10');
    });
});

describe('F3, R2b: payroll deducts at most the day\'s missed minutes', function () {
    function rvwLateDay(string $day): array
    {
        $world = rvwWorld();
        AttendanceSetting::updateOrCreate(['tenant_id' => $world['tenant']->id], [
            ...AttendanceSetting::defaults(), 'lateness_deduction_enabled' => true, 'lateness_deduction_basis' => 'Work rules, clause 12',
        ]);
        $first = rvwRecord($world['tenant'], $world['employee'], $world['s1'], $day, '08:25', '10:00', AttendanceStatus::EARLY_LEAVE);
        $second = rvwRecord($world['tenant'], $world['employee'], $world['s1'], $day, '13:01', '17:30', AttendanceStatus::LATE);
        $first->update(['metadata' => ['pay_deduct_minutes' => 121, 'lateness_correction_id' => 'approved-1']]);

        return [...$world, 'first' => $first, 'second' => $second];
    }

    it('deducts what was decided while the day still misses that much', function () {
        ['employee' => $employee, 'tenant' => $tenant] = rvwLateDay('2027-01-13');
        $start = Carbon::parse('2027-01-11');
        $figures = app(PayrollEngine::class)->attendanceFigures($employee->fresh(), $start, Carbon::parse('2027-01-17'), app(StatutoryRules::class)->for($tenant, $start), true);

        expect($figures['lateness_minutes'])->toBe(121);
    });

    it('cuts the deduction to the day\'s missed minutes when a later entry fills the gap, and says so', function () {
        ['employee' => $employee, 'tenant' => $tenant] = rvwLateDay('2027-01-13');
        rvwRecord($tenant, $employee, null, '2027-01-13', '10:00', '13:01', AttendanceStatus::PRESENT, ['source' => AttendanceSource::MANUAL]);
        $start = Carbon::parse('2027-01-11');
        $rules = app(StatutoryRules::class)->for($tenant, $start);

        $figures = app(PayrollEngine::class)->attendanceFigures($employee->fresh(), $start, Carbon::parse('2027-01-17'), $rules, true);
        $row = rvwRow($tenant, $employee, '2027-01-11', '2027-01-17');

        expect($figures['lateness_minutes'])->toBe(0)
            ->and($row['totals']['lateness_deduct_minutes'])->toBe(0)
            ->and($row['totals']['lateness_capped_days'])->toBe([['date' => '2027-01-13', 'decided' => 121, 'missed' => 0, 'deducted' => 0]]);
    });

    it('lists the capped day for HR in reconciliation', function () {
        ['employee' => $employee, 'tenant' => $tenant] = rvwLateDay('2027-01-13');
        rvwRecord($tenant, $employee, null, '2027-01-13', '10:00', '13:01', AttendanceStatus::PRESENT, ['source' => AttendanceSource::MANUAL]);

        $rows = app(AttendanceReconciliation::class)->forPeriod($tenant, Carbon::parse('2027-01-11'), Carbon::parse('2027-01-17'))['employees'];
        $types = collect($rows)->flatMap(fn (array $r): array => $r['exceptions'])->pluck('type', 'date')->all();

        expect($types['2027-01-13'] ?? null)->toBe('lateness_above_day');
    });

    it('does not move a day before the date', function () {
        ['employee' => $employee, 'tenant' => $tenant] = rvwLateDay('2026-12-15');
        rvwRecord($tenant, $employee, null, '2026-12-15', '10:00', '13:01', AttendanceStatus::PRESENT, ['source' => AttendanceSource::MANUAL]);
        $start = Carbon::parse('2026-12-14');
        $figures = app(PayrollEngine::class)->attendanceFigures($employee->fresh(), $start, Carbon::parse('2026-12-20'), app(StatutoryRules::class)->for($tenant, $start), true);

        expect($figures['lateness_minutes'])->toBe(121);
    });

    it('takes a lock per person and work date at approval, so two approvals at one moment cannot both pass', function () {
        ['employee' => $employee, 'tenant' => $tenant, 'second' => $second] = rvwLateDay('2027-01-13');
        $correction = AttendanceCorrection::factory()->create([
            'tenant_id' => $tenant->id, 'attendance_record_id' => $second->id, 'employee_id' => $employee->id,
            'kind' => CorrectionKind::LATENESS, 'status' => CorrectionStatus::PENDING, 'date' => '2027-01-13',
            'proposed_check_in' => null, 'proposed_check_out' => null, 'deduct_minutes' => 0,
        ]);
        actingAsUser(['role' => UserRole::FINANCE_ADMIN], $tenant);

        $lock = Cache::lock("lateness-day:{$tenant->id}:{$employee->id}:2027-01-13", 30);
        expect($lock->get())->toBeTrue();

        test()->putJson("http://{$tenant->subdomain}.ethr.test/api/v1/attendance/corrections/{$correction->public_id}/approve")
            ->assertStatus(409)
            ->assertJsonPath('type', 'https://ethr.et/errors/lateness-day-busy');

        $lock->release();
    });
});

describe('R10b: one reconciliation exception for a day with missed minutes, whatever the statuses', function () {
    it('lists a day whose only miss is an inner gap, and none for a day with 0', function () {
        ['tenant' => $tenant, 'employee' => $employee, 's1' => $s1] = rvwWorld();
        AttendanceSetting::updateOrCreate(['tenant_id' => $tenant->id], [
            ...AttendanceSetting::defaults(), 'lateness_deduction_enabled' => true, 'lateness_deduction_basis' => 'Work rules, clause 12',
        ]);
        rvwRecord($tenant, $employee, $s1, '2027-01-13', '08:30', '10:00');
        rvwRecord($tenant, $employee, $s1, '2027-01-13', '14:00', '17:30');
        rvwRecord($tenant, $employee, $s1, '2027-01-14', '08:30', '17:30');

        $rows = app(AttendanceReconciliation::class)->forPeriod($tenant, Carbon::parse('2027-01-11'), Carbon::parse('2027-01-17'))['employees'];
        $items = collect($rows)->flatMap(fn (array $r): array => $r['exceptions'])->whereIn('type', ['late_arrival', 'early_leave'])->values();

        expect($items)->toHaveCount(1)
            ->and($items[0]['date'])->toBe('2027-01-13')
            ->and($items[0]['minutes'])->toBe(180);
    });
});

describe('F9, F10: the employee screens read the day as the timesheet does', function () {
    it('shows the dashboard\'s today from attended records only, after the date', function () {
        ['tenant' => $tenant, 'employee' => $employee, 's1' => $s1] = rvwWorld();
        Carbon::setTestNow(Carbon::parse('2027-01-13 18:00', 'Africa/Addis_Ababa'));
        rvwRecord($tenant, $employee, $s1, '2027-01-13', '08:30', '12:00', AttendanceStatus::VOIDED);
        rvwRecord($tenant, $employee, $s1, '2027-01-13', '08:30', '12:00');
        rvwRecord($tenant, $employee, $s1, '2027-01-13', '14:00', '17:30');
        $user = createUser(['role' => UserRole::EMPLOYEE, 'employee_id' => $employee->id], $tenant);

        $today = app(EmployeeDashboardService::class)->assemble($user)['attendance_today'];

        expect($today['status'])->toBe('checked_out')->and($today['worked_minutes'])->toBe(420);
    });

    it('applies the clip to the employee dashboard and the timeline', function () {
        ['tenant' => $tenant, 'employee' => $employee] = rvwWorld();
        $night = Shift::factory()->create([
            'tenant_id' => $tenant->id, 'name' => 'S6', 'start_time' => '22:00', 'end_time' => '06:00',
            'crosses_midnight' => true, 'working_days' => '1,2,3,4,5,6,7',
        ]);
        rvwRecord($tenant, $employee, $night, '2027-01-14', '22:00', '+1 06:30');
        rvwRecord($tenant, $employee, null, '2027-01-15', '06:00', '10:00', AttendanceStatus::PRESENT, ['source' => AttendanceSource::MANUAL]);

        $hr = actingAsUser(['role' => UserRole::HR_ADMIN], $tenant);
        $days = collect(test()->getJson("http://{$tenant->subdomain}.ethr.test/api/v1/employees/{$employee->public_id}/attendance/timeline?from=2027-01-14&to=2027-01-16")
            ->assertOk()->json('days'))->keyBy('date');

        expect($days['2027-01-15']['worked_minutes'])->toBe(210);

        Carbon::setTestNow(Carbon::parse('2027-01-15 12:00', 'Africa/Addis_Ababa'));
        $user = createUser(['role' => UserRole::EMPLOYEE, 'employee_id' => $employee->id], $tenant);
        $today = app(EmployeeDashboardService::class)->assemble($user)['attendance_today'];

        expect($today['worked_minutes'])->toBe(210);
        unset($hr);
    });
});

describe('F11: the calculation log says what the reading is', function () {
    it('records attendance.day_reading as its two rows, not the value at the period\'s first day', function () {
        ['tenant' => $tenant, 'employee' => $employee] = rvwWorld();
        $user = actingAsUser(['role' => UserRole::FINANCE_ADMIN], $tenant);
        $run = app(PayrollEngine::class)->process($tenant->id, Carbon::parse('2026-12-10'), Carbon::parse('2027-01-08'), $user->id)->run;
        $entry = PayrollEntry::query()->where('payroll_run_id', $run->id)->where('employee_id', $employee->id)->firstOrFail();

        // MySQL 8 stores a JSON object's keys in its own order, so the keys are sorted before comparing.
        $value = $entry->calculation_log['statutory_rules']['rules']['attendance.day_reading']['value'];
        ksort($value);

        expect($value)->toBe(['day_from' => '2027-01-01', 'per_record_until' => '2026-12-31']);
    });
});

describe('F13', function () {
    it('names the other record in Afaan Oromoo as "galmee kaan irratti"', function () {
        $om = json_decode((string) file_get_contents(base_path('../src/src/lib/i18n/locales/om.json')), true);

        expect($om['attendance.conflicts.counted_on'])->toContain('galmee kaan irratti');
    });
});

describe('F4: a list does not run a query per row after the date', function () {
    /** One person with two records and a conflict, on a day after the date. */
    function rvwPerson(Tenant $tenant, Shift $shift, int $n): void
    {
        $employee = Employee::factory()->create(['tenant_id' => $tenant->id, 'hire_date' => '2025-01-01']);
        $a = rvwRecord($tenant, $employee, $shift, '2027-01-13', '08:30', '10:00', AttendanceStatus::EARLY_LEAVE);
        $b = rvwRecord($tenant, $employee, $shift, '2027-01-13', '14:00', '17:30', AttendanceStatus::LATE);
        AttendanceConflict::create([
            'tenant_id' => $tenant->id, 'employee_id' => $employee->id, 'record_a_id' => $a->id, 'record_b_id' => $b->id,
            'conflict_type' => ConflictType::MULTI_SOURCE_FAR,
        ]);
        AttendanceCorrection::factory()->create([
            'tenant_id' => $tenant->id, 'attendance_record_id' => $b->id, 'employee_id' => $employee->id,
            'kind' => CorrectionKind::CORRECTION, 'status' => CorrectionStatus::PENDING, 'date' => '2027-01-13',
        ]);
    }

    /** @return array<string, int> queries a request made, by path */
    function rvwQueries(Tenant $tenant, array $paths): array
    {
        $counts = [];
        foreach ($paths as $path) {
            DB::flushQueryLog();
            DB::enableQueryLog();
            test()->getJson("http://{$tenant->subdomain}.ethr.test/api/v1/{$path}")->assertOk();
            $counts[$path] = count(DB::getQueryLog());
            DB::disableQueryLog();
        }

        return $counts;
    }

    it('keeps the record, conflict, correction and intelligence lists flat in the number of rows', function () {
        ['tenant' => $tenant, 's1' => $s1] = rvwWorld();
        actingAsUser(['role' => UserRole::HR_ADMIN], $tenant);
        $paths = ['attendance', 'attendance/conflicts', 'attendance/corrections', 'attendance/intelligence'];

        rvwPerson($tenant, $s1, 1);
        rvwPerson($tenant, $s1, 2);
        rvwQueries($tenant, $paths); // the first request of a process pays for what it caches
        $few = rvwQueries($tenant, $paths);
        foreach (range(3, 8) as $n) {
            rvwPerson($tenant, $s1, $n);
        }
        $many = rvwQueries($tenant, $paths);

        expect($many)->toBe($few);
    });

    it('keeps reconciliation flat in the number of days and people', function () {
        ['tenant' => $tenant, 's1' => $s1] = rvwWorld();
        AttendanceSetting::updateOrCreate(['tenant_id' => $tenant->id], [
            ...AttendanceSetting::defaults(), 'lateness_deduction_enabled' => true, 'lateness_deduction_basis' => 'Work rules, clause 12',
        ]);
        $count = function () use ($tenant): int {
            Cache::flush();
            DB::flushQueryLog();
            DB::enableQueryLog();
            app(AttendanceReconciliation::class)->forPeriod($tenant, Carbon::parse('2027-01-11'), Carbon::parse('2027-01-17'));
            $n = count(DB::getQueryLog());
            DB::disableQueryLog();

            return $n;
        };

        rvwPerson($tenant, $s1, 1);
        $count(); // the first call of a process pays for what it caches
        $few = $count();
        foreach (range(2, 7) as $n) {
            rvwPerson($tenant, $s1, $n);
        }

        expect($count())->toBe($few);
    });
});

describe('finding 5: no reader runs a query per decided day', function () {
    /** A record in at 09:00 (late 30 on S1) with an approved lateness decision of $decided minutes written on it. */
    function rvwDecidedDay(Tenant $tenant, Employee $employee, Shift $shift, string $day, int $decided): void
    {
        rvwRecord($tenant, $employee, $shift, $day, '09:00', '17:30', AttendanceStatus::LATE, ['metadata' => ['pay_deduct_minutes' => $decided, 'lateness_correction_id' => 'c-'.$day]]);
    }

    /** @return array{int, mixed} queries counted, and what the call returned */
    function rvwCount(Closure $call): array
    {
        Cache::flush();
        DB::flushQueryLog();
        DB::enableQueryLog();
        $result = $call();
        $n = count(DB::getQueryLog());
        DB::disableQueryLog();

        return [$n, $result];
    }

    it('keeps the timesheet and reconciliation flat in the number of decided days, and deducts min(decided, missed)', function () {
        ['tenant' => $tenant, 'employee' => $employee, 's1' => $s1] = rvwWorld();
        AttendanceSetting::updateOrCreate(['tenant_id' => $tenant->id], [
            ...AttendanceSetting::defaults(), 'lateness_deduction_enabled' => true, 'lateness_deduction_basis' => 'Work rules, clause 12',
        ]);
        $sheet = fn (): array => rvwCount(fn (): array => rvwRow($tenant, $employee, '2027-01-11', '2027-01-17')['totals']);
        $reconcile = fn (): array => rvwCount(fn (): array => app(AttendanceReconciliation::class)->forPeriod($tenant, Carbon::parse('2027-01-11'), Carbon::parse('2027-01-17')));

        rvwDecidedDay($tenant, $employee, $s1, '2027-01-11', 100);
        rvwDecidedDay($tenant, $employee, $s1, '2027-01-12', 20);
        $sheet();
        $reconcile(); // the first call of a process pays for what it caches
        [$sheetFew, $totalsFew] = $sheet();
        [$reconcileFew] = $reconcile();

        foreach (['2027-01-13', '2027-01-14', '2027-01-15'] as $day) {
            rvwDecidedDay($tenant, $employee, $s1, $day, 100);
        }
        [$sheetMany, $totalsMany] = $sheet();
        [$reconcileMany, $reconciled] = $reconcile();
        $capped = collect($reconciled['by_type'])->firstWhere('type', AttendanceReconciliation::TYPE_LATENESS_ABOVE_DAY)['count'] ?? 0;

        expect($sheetMany)->toBe($sheetFew)
            ->and($reconcileMany)->toBe($reconcileFew)
            ->and($totalsFew['lateness_deduct_minutes'])->toBe(30 + 20)
            ->and($totalsMany['lateness_deduct_minutes'])->toBe(30 + 20 + 30 + 30 + 30)
            ->and($totalsMany['lateness_capped_days'])->toHaveCount(4)
            ->and($capped)->toBe(4);
    });
});

describe('R2c: a day whose decided lateness is above its missed minutes is listed and never blocks approval', function () {
    it('lists one lateness_above_day item, counts none as blocking, and does not refuse approval in required mode', function () {
        ['tenant' => $tenant, 'employee' => $employee, 's1' => $s1] = rvwWorld();
        AttendanceSetting::updateOrCreate(['tenant_id' => $tenant->id], [
            ...AttendanceSetting::defaults(), 'lateness_deduction_enabled' => true, 'lateness_deduction_basis' => 'Work rules, clause 12',
            'reconciliation_mode' => 'required',
        ]);
        $record = rvwRecord($tenant, $employee, $s1, '2027-01-13', '09:00', '17:30', AttendanceStatus::LATE, ['metadata' => ['pay_deduct_minutes' => 100, 'lateness_correction_id' => 'c-1']]);
        AttendanceCorrection::factory()->approved()->create([
            'tenant_id' => $tenant->id, 'attendance_record_id' => $record->id, 'employee_id' => $employee->id,
            'kind' => CorrectionKind::LATENESS, 'date' => '2027-01-13', 'proposed_check_in' => null, 'proposed_check_out' => null, 'deduct_minutes' => 100,
        ]);
        $finance = actingAsUser(['role' => UserRole::FINANCE_ADMIN], $tenant);
        $run = app(PayrollEngine::class)->process($tenant->id, Carbon::parse('2027-01-13'), Carbon::parse('2027-01-13'), $finance->id)->run;

        $reconciled = app(AttendanceReconciliation::class)->forPeriod($tenant, Carbon::parse('2027-01-13'), Carbon::parse('2027-01-13'));
        $listed = collect($reconciled['employees'])->flatMap(fn (array $row): array => $row['exceptions'])->where('state', '!=', AttendanceReconciliation::STATE_RESOLVED);

        expect($listed->pluck('type')->all())->toBe([AttendanceReconciliation::TYPE_LATENESS_ABOVE_DAY])
            ->and($listed->first()['state'])->toBe(AttendanceReconciliation::STATE_OPEN)
            ->and($reconciled['totals']['blocking'])->toBe(0)
            ->and(app(AttendanceReconciliation::class)->blocking($tenant, Carbon::parse('2027-01-13'), Carbon::parse('2027-01-13')))->toBe(0);

        actingAsUser(['role' => UserRole::TENANT_ADMIN], $tenant);
        test()->putJson("http://{$tenant->subdomain}.ethr.test/api/v1/payroll/runs/{$run->public_id}/approve")->assertOk();
    });
});

describe('R6b: a work date with a record in an overlap pair across the date is read as before as a whole', function () {
    it('reads 2027-01-01 per record when its entry overlaps the night record of 2026-12-31', function () {
        ['tenant' => $tenant, 'employee' => $employee, 's1' => $s1] = rvwWorld();
        $night = Shift::factory()->create([
            'tenant_id' => $tenant->id, 'name' => 'S5', 'start_time' => '22:00', 'end_time' => '06:00',
            'crosses_midnight' => true, 'working_days' => '1,2,3,4,5',
        ]);
        rvwRecord($tenant, $employee, $night, '2026-12-31', '22:00', '+1 06:30');
        rvwRecord($tenant, $employee, $s1, '2027-01-01', '06:00', '18:00', AttendanceStatus::PRESENT, ['source' => AttendanceSource::MANUAL]);
        rvwRecord($tenant, $employee, $s1, '2027-01-01', '19:00', '20:00', AttendanceStatus::PRESENT, ['source' => AttendanceSource::MANUAL]);

        $cell = rvwCell($tenant, $employee, '2027-01-01');

        expect($cell['worked_minutes'])->toBe(660)->and($cell['check_ok'])->toBeTrue();
    });
});

describe('finding 10: the timeline keeps null for a day with no closed record', function () {
    it('shows worked_minutes null for an open record on a day read as a day, as before the date', function () {
        ['tenant' => $tenant, 'employee' => $employee, 's1' => $s1] = rvwWorld();
        rvwRecord($tenant, $employee, $s1, '2027-01-13', '08:30', null);
        actingAsUser(['role' => UserRole::HR_ADMIN], $tenant);

        $days = collect(test()->getJson("http://{$tenant->subdomain}.ethr.test/api/v1/employees/{$employee->public_id}/attendance/timeline?from=2027-01-13&to=2027-01-13")
            ->assertOk()->json('days'))->keyBy('date');

        expect($days['2027-01-13']['worked_minutes'])->toBeNull();
    });
});
