<?php

declare(strict_types=1);

use App\Enums\AttendanceSource;
use App\Enums\AttendanceStatus;
use App\Models\AttendanceRecord;
use App\Models\Employee;
use App\Models\Shift;
use App\Models\StatutoryParameter;
use App\Models\Tenant;
use App\Services\Attendance\AttendanceEngine;
use App\Services\Attendance\DayMinutes;
use App\Services\Attendance\TimesheetLedger;
use App\Services\Payroll\StatutoryRules;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/*
 * AR-MIN-08, AR-MIN-09 and AR-OT-14, ruled by the owner through the development
 * session on 2026-12-01 and amended 2026-12-02 (R0 to R10); no accountant has
 * signed. From the work date in `attendance.day_reading` (2027-01-01) a day's
 * worked, late and early minutes are the DAY's, read from the union of its
 * records, and overlapping records pay overtime once on a carrier rated with
 * the group's span. Before that date nothing changes.
 *
 * Every case runs twice: on a Wednesday after the date (2027-01-13, Saturday
 * 2027-01-16) and, with the same punches, on a Tuesday before it (2026-10-13,
 * Saturday 2026-10-17), where the figures are those the engine gave before
 * this change. The clock is after both, so no day is today.
 */

const DMIN_WEEKDAY = ['after' => '2027-01-13', 'before' => '2026-10-13'];
const DMIN_SATURDAY = ['after' => '2027-01-16', 'before' => '2026-10-17'];
const DMIN_FRIDAY = ['after' => '2027-01-15', 'before' => '2026-10-16'];

beforeEach(function () {
    Carbon::setTestNow(Carbon::parse('2027-01-20 10:00', 'Africa/Addis_Ababa'));
});

afterEach(fn () => Carbon::setTestNow());

/** "08:25", or "+1 06:30" for the next calendar day, as a UTC moment in Addis Ababa. */
function dminAt(string $day, string $time): Carbon
{
    if (str_starts_with($time, '+1 ')) {
        return Carbon::parse($day.' '.substr($time, 3), 'Africa/Addis_Ababa')->addDay()->utc();
    }

    return Carbon::parse("$day $time", 'Africa/Addis_Ababa')->utc();
}

/** @return array{tenant: Tenant, employee: Employee, s1: Shift} */
function dminWorld(): array
{
    $tenant = createTenant();
    $employee = Employee::factory()->create(['tenant_id' => $tenant->id, 'hire_date' => '2025-01-01', 'salary_cents' => 1_000_000]);
    // S1: 08:30 to 17:30, grace 15, early-departure allowance 15, break 60, Monday to Friday.
    $s1 = Shift::factory()->default()->create(['tenant_id' => $tenant->id, 'name' => 'S1']);

    return ['tenant' => $tenant, 'employee' => $employee, 's1' => $s1];
}

function dminRecord(Tenant $tenant, Employee $employee, ?Shift $shift, string $day, ?string $in, ?string $out, AttendanceStatus $status = AttendanceStatus::PRESENT, AttendanceSource $source = AttendanceSource::WEB): AttendanceRecord
{
    return AttendanceRecord::factory()->create([
        'tenant_id' => $tenant->id,
        'employee_id' => $employee->id,
        'shift_id' => $shift?->id,
        'date' => $day,
        'check_in' => $in === null ? null : dminAt($day, $in),
        'check_out' => $out === null ? null : dminAt($day, $out),
        'status' => $status,
        'source' => $source,
    ]);
}

/**
 * The ledger's cell for one day, and the period's overtime by type for it.
 *
 * @return array<string, mixed>
 */
function dminCell(Tenant $tenant, Employee $employee, string $day): array
{
    $rules = app(StatutoryRules::class)->for($tenant, Carbon::parse($day));
    $row = app(TimesheetLedger::class)->build(collect([$employee->fresh()]), Carbon::parse($day), Carbon::parse($day), $rules, false)['employees'][$employee->id];

    return $row['cells'][$day] + ['check_ok' => $row['check_ok'], 'totals' => $row['totals']];
}

/** @return array<string, int> */
function dminOvertime(array $cell): array
{
    $overtime = array_filter($cell['overtime']);
    ksort($overtime);

    return $overtime;
}

describe('the seeded reading (R0)', function () {
    it('is two locked platform rows: the old reading until 2026-12-31 and the day reading from 2027-01-01', function () {
        $rows = DB::table('statutory_parameters')->where('code', 'attendance.day_reading')->orderBy('effective_from')->get();

        expect($rows)->toHaveCount(2)
            ->and($rows[0]->effective_from)->toBe('2016-07-08')
            ->and($rows[0]->effective_to)->toBe('2026-12-31')
            ->and(json_decode((string) $rows[0]->value))->toBe('per_record')
            ->and($rows[1]->effective_from)->toBe('2027-01-01')
            ->and($rows[1]->effective_to)->toBeNull()
            ->and(json_decode((string) $rows[1]->value))->toBe('day')
            ->and($rows->pluck('tenant_id')->filter()->all())->toBe([])
            ->and($rows->pluck('enforcement')->unique()->all())->toBe(['locked'])
            ->and($rows->pluck('domain')->unique()->all())->toBe(['payroll'])
            ->and((bool) $rows[1]->confirmed)->toBeFalse()
            ->and((string) $rows[1]->legal_reference)->toContain('no accountant has signed');
    });

    it('is shown in the rules an organisation resolves, on both sides of the date', function () {
        $tenant = createTenant();
        $rules = app(StatutoryRules::class);

        expect($rules->for($tenant, Carbon::parse('2026-12-31'))->find('attendance.day_reading'))->toBe('per_record')
            ->and($rules->for($tenant, Carbon::parse('2027-01-01'))->find('attendance.day_reading'))->toBe('day');
    });

    it('is not a row an organisation can replace', function () {
        $tenant = createTenant();
        StatutoryParameter::query()->withoutGlobalScope('tenant')->create([
            'tenant_id' => $tenant->id,
            'code' => 'attendance.day_reading',
            'domain' => 'payroll',
            'value' => 'per_record',
            'enforcement' => 'default',
            'effective_from' => '2027-01-01',
        ]);

        expect(app(StatutoryRules::class)->for($tenant, Carbon::parse('2027-02-01'))->find('attendance.day_reading'))->toBe('day');
    });

    it('answers the old reading and throws nothing when the rows are missing (deploy before migrate)', function () {
        ['tenant' => $tenant, 'employee' => $employee, 's1' => $s1] = dminWorld();
        DB::table('statutory_parameters')->where('code', 'attendance.day_reading')->delete();
        app(StatutoryRules::class)->forget();

        $day = DMIN_WEEKDAY['after'];
        dminRecord($tenant, $employee, $s1, $day, '08:25', '10:00', AttendanceStatus::EARLY_LEAVE);
        dminRecord($tenant, $employee, $s1, $day, '13:01', '17:30', AttendanceStatus::LATE);
        $cell = dminCell($tenant, $employee, $day);

        expect($cell['worked_minutes'])->toBe(244)
            ->and($cell['late_minutes'])->toBe(271)
            ->and($cell['early_minutes'])->toBe(450);
    });
});

describe('a day with two records on a workday', function () {
    it('GC-DAYMIN-001: a return after a long lunch reads as one day, the gap beyond the break counting as missed', function (string $when, int $worked, int $late, int $early, ?int $missed) {
        ['tenant' => $tenant, 'employee' => $employee, 's1' => $s1] = dminWorld();
        $day = DMIN_WEEKDAY[$when];
        dminRecord($tenant, $employee, $s1, $day, '08:25', '10:00', AttendanceStatus::EARLY_LEAVE);
        dminRecord($tenant, $employee, $s1, $day, '13:01', '17:30', AttendanceStatus::LATE);

        $cell = dminCell($tenant, $employee, $day);

        expect($cell['worked_minutes'])->toBe($worked)
            ->and($cell['late_minutes'])->toBe($late)
            ->and($cell['early_minutes'])->toBe($early)
            ->and(dminMissedOf($cell, $missed))->toBe($missed)
            ->and($cell['check_ok'])->toBeTrue();
    })->with([
        'before the date' => ['before', 244, 271, 450, null],
        'after the date' => ['after', 364, 0, 0, 121],
    ]);

    it('GC-DAYMIN-002: a far entry overlapping the live record is counted once, less the break once', function (string $when, int $worked, int $late, int $early) {
        ['tenant' => $tenant, 'employee' => $employee, 's1' => $s1] = dminWorld();
        $day = DMIN_WEEKDAY[$when];
        dminRecord($tenant, $employee, $s1, $day, '08:20', '17:21');
        dminRecord($tenant, $employee, $s1, $day, '07:21', '08:23', AttendanceStatus::PRESENT, AttendanceSource::MANUAL);

        $cell = dminCell($tenant, $employee, $day);

        expect($cell['worked_minutes'])->toBe($worked)
            ->and($cell['late_minutes'])->toBe($late)
            ->and($cell['early_minutes'])->toBe($early)
            ->and(dminOvertime($cell))->toBe([])
            ->and($cell['check_ok'])->toBeTrue();
    })->with([
        'before the date' => ['before', 481, 0, 0],
        'after the date' => ['after', 540, 0, 0],
    ]);

    it('GC-DAYMIN-003: a second session still open leaves the day not settled and its early minutes at 0', function (string $when, int $worked, int $late, int $early) {
        ['tenant' => $tenant, 'employee' => $employee, 's1' => $s1] = dminWorld();
        $day = DMIN_WEEKDAY[$when];
        dminRecord($tenant, $employee, $s1, $day, '08:30', '12:00', AttendanceStatus::EARLY_LEAVE);
        dminRecord($tenant, $employee, $s1, $day, '15:31', null, AttendanceStatus::LATE);

        $cell = dminCell($tenant, $employee, $day);

        expect($cell['worked_minutes'])->toBe($worked)
            ->and($cell['late_minutes'])->toBe($late)
            ->and($cell['early_minutes'])->toBe($early);
    })->with([
        'before the date' => ['before', 150, 421, 330],
        'after the date' => ['after', 210, 0, 0],
    ]);

    it('GC-DAYMIN-004: two sessions with four hours between them lose the gap beyond the break', function (string $when, int $worked, int $late, int $early, ?int $missed) {
        ['tenant' => $tenant, 'employee' => $employee, 's1' => $s1] = dminWorld();
        $day = DMIN_WEEKDAY[$when];
        dminRecord($tenant, $employee, $s1, $day, '08:30', '10:00', AttendanceStatus::EARLY_LEAVE);
        dminRecord($tenant, $employee, $s1, $day, '14:00', '17:30', AttendanceStatus::LATE);

        $cell = dminCell($tenant, $employee, $day);

        expect($cell['worked_minutes'])->toBe($worked)
            ->and($cell['late_minutes'])->toBe($late)
            ->and($cell['early_minutes'])->toBe($early)
            ->and(dminMissedOf($cell, $missed))->toBe($missed);
    })->with([
        'before the date' => ['before', 180, 330, 450, null],
        'after the date' => ['after', 300, 0, 0, 180],
    ]);

    it('GC-DAYMIN-005: an hour between an early session and the shift is the break', function (string $when, int $worked, ?int $missed) {
        ['tenant' => $tenant, 'employee' => $employee, 's1' => $s1] = dminWorld();
        $day = DMIN_WEEKDAY[$when];
        dminRecord($tenant, $employee, $s1, $day, '07:00', '07:30');
        dminRecord($tenant, $employee, $s1, $day, '08:30', '17:30');

        $cell = dminCell($tenant, $employee, $day);

        expect($cell['worked_minutes'])->toBe($worked)
            ->and($cell['late_minutes'])->toBe(0)
            ->and($cell['early_minutes'])->toBe(0)
            ->and(dminMissedOf($cell, $missed))->toBe($missed)
            ->and(dminOvertime($cell))->toBe([]);
    })->with([
        'before the date' => ['before', 480, null],
        'after the date' => ['after', 570, 0],
    ]);
});

describe('a split shift', function () {
    /** SP1: 08:00 to 12:00 and 14:00 to 18:00, grace 10, early departure 15, no break. */
    function dminSplit(Tenant $tenant): Shift
    {
        return Shift::factory()->create([
            'tenant_id' => $tenant->id, 'name' => 'SP1', 'start_time' => '08:00', 'end_time' => '18:00',
            'split_out_time' => '12:00', 'split_in_time' => '14:00', 'grace_minutes' => 10,
            'early_departure_minutes' => 15, 'break_minutes' => 0, 'working_days' => '1,2,3,4,5',
        ]);
    }

    it('GC-DAYMIN-006: one record plus a later entry loses the scheduled gap once', function (string $when) {
        ['tenant' => $tenant, 'employee' => $employee] = dminWorld();
        $sp1 = dminSplit($tenant);
        $day = DMIN_WEEKDAY[$when];
        dminRecord($tenant, $employee, $sp1, $day, '08:00', '18:00');
        dminRecord($tenant, $employee, $sp1, $day, '18:30', '20:00', AttendanceStatus::PRESENT, AttendanceSource::MANUAL);

        expect(dminCell($tenant, $employee, $day)['worked_minutes'])->toBe(570);
    })->with(['before the date' => ['before'], 'after the date' => ['after']]);

    it('GC-DAYMIN-007: the same day as two records reads a late return as late', function (string $when, int $late, int $worked) {
        ['tenant' => $tenant, 'employee' => $employee] = dminWorld();
        $sp1 = dminSplit($tenant);
        $day = DMIN_WEEKDAY[$when];
        dminRecord($tenant, $employee, $sp1, $day, '08:00', '12:00');
        dminRecord($tenant, $employee, $sp1, $day, '14:30', '18:00', AttendanceStatus::LATE);

        $cell = dminCell($tenant, $employee, $day);

        expect($cell['late_minutes'])->toBe($late)
            ->and($cell['early_minutes'])->toBe(0)
            ->and($cell['worked_minutes'])->toBe($worked)
            ->and(dminMissedOf($cell, $late))->toBe($late);
    })->with([
        'before the date' => ['before', 30, 450],
        'after the date' => ['after', 30, 450],
    ]);
});

describe('overlapping records pay overtime once, on a carrier rated with the group span', function () {
    it('GC-OT-017: a tail entry overlapping the live record', function (string $when, array $overtime, int $worked) {
        ['tenant' => $tenant, 'employee' => $employee, 's1' => $s1] = dminWorld();
        $day = DMIN_WEEKDAY[$when];
        dminRecord($tenant, $employee, $s1, $day, '08:30', '17:30');
        dminRecord($tenant, $employee, $s1, $day, '17:00', '20:00', AttendanceStatus::PRESENT, AttendanceSource::MANUAL);

        $cell = dminCell($tenant, $employee, $day);

        expect(dminOvertime($cell))->toBe($overtime)
            ->and($cell['worked_minutes'])->toBe($worked)
            ->and($cell['check_ok'])->toBeTrue();
    })->with([
        'before the date' => ['before', [], 480],
        'after the date' => ['after', ['normal' => 150], 630],
    ]);

    it('GC-OT-018: a chain of three is one group, rated from its first check-in to its last check-out', function (string $when, array $overtime, int $worked) {
        ['tenant' => $tenant, 'employee' => $employee, 's1' => $s1] = dminWorld();
        $day = DMIN_WEEKDAY[$when];
        dminRecord($tenant, $employee, $s1, $day, '08:30', '12:00', AttendanceStatus::EARLY_LEAVE);
        dminRecord($tenant, $employee, $s1, $day, '11:30', '18:00', AttendanceStatus::PRESENT, AttendanceSource::MANUAL);
        dminRecord($tenant, $employee, $s1, $day, '17:45', '20:00', AttendanceStatus::PRESENT, AttendanceSource::MANUAL);

        $cell = dminCell($tenant, $employee, $day);

        expect(dminOvertime($cell))->toBe($overtime)
            ->and($cell['worked_minutes'])->toBe($worked)
            ->and($cell['check_ok'])->toBeTrue();
    })->with([
        'before the date' => ['before', ['normal' => 30], 330],
        'after the date' => ['after', ['normal' => 150], 630],
    ]);

    it('GC-OT-019: two rest-day entries with the person\'s shift pay the group span as rest-day minutes', function (string $when, array $overtime, int $worked) {
        ['tenant' => $tenant, 'employee' => $employee, 's1' => $s1] = dminWorld();
        $day = DMIN_SATURDAY[$when];
        dminRecord($tenant, $employee, $s1, $day, '09:00', '13:00', AttendanceStatus::PRESENT, AttendanceSource::MANUAL);
        dminRecord($tenant, $employee, $s1, $day, '12:00', '15:00', AttendanceStatus::PRESENT, AttendanceSource::MANUAL);

        $cell = dminCell($tenant, $employee, $day);

        expect(dminOvertime($cell))->toBe($overtime)
            ->and($cell['worked_minutes'])->toBe($worked);
    })->with([
        'before the date' => ['before', ['rest_day' => 240], 180],
        'after the date' => ['after', ['rest_day' => 360], 300],
    ]);

    it('GC-OT-020: two rest-day entries with no shift at a Monday to Friday organisation', function (string $when, array $overtime, int $worked) {
        ['tenant' => $tenant, 'employee' => $employee] = dminWorld();
        $day = DMIN_SATURDAY[$when];
        dminRecord($tenant, $employee, null, $day, '09:00', '13:00', AttendanceStatus::PRESENT, AttendanceSource::MANUAL);
        dminRecord($tenant, $employee, null, $day, '12:00', '15:00', AttendanceStatus::PRESENT, AttendanceSource::MANUAL);

        $cell = dminCell($tenant, $employee, $day);

        expect(dminOvertime($cell))->toBe($overtime)
            ->and($cell['worked_minutes'])->toBe($worked);
    })->with([
        'before the date' => ['before', ['rest_day' => 240], 240],
        'after the date' => ['after', ['rest_day' => 360], 360],
    ]);

    it('GC-OT-021: records that only touch are not a group, and both pay', function (string $when, array $overtime, int $worked) {
        ['tenant' => $tenant, 'employee' => $employee, 's1' => $s1] = dminWorld();
        $day = DMIN_WEEKDAY[$when];
        dminRecord($tenant, $employee, $s1, $day, '08:30', '17:30');
        dminRecord($tenant, $employee, $s1, $day, '17:30', '19:00', AttendanceStatus::PRESENT, AttendanceSource::MANUAL);

        $cell = dminCell($tenant, $employee, $day);

        expect(dminOvertime($cell))->toBe($overtime)
            ->and($cell['worked_minutes'])->toBe($worked);
    })->with([
        'before the date' => ['before', ['normal' => 90], 510],
        'after the date' => ['after', ['normal' => 90], 570],
    ]);

    it('GC-OT-022: an entry on the next work date that overlaps a night record is read from that record\'s check-out (R6)', function (string $when, array $saturday) {
        ['tenant' => $tenant, 'employee' => $employee] = dminWorld();
        $night = Shift::factory()->create([
            'tenant_id' => $tenant->id, 'name' => 'S2', 'start_time' => '22:00', 'end_time' => '06:00',
            'crosses_midnight' => true, 'working_days' => '1,2,3,4,5,6,7',
        ]);
        $friday = DMIN_FRIDAY[$when];
        $day = DMIN_SATURDAY[$when];
        dminRecord($tenant, $employee, $night, $friday, '22:00', '+1 06:30');
        dminRecord($tenant, $employee, null, $day, '06:00', '10:00', AttendanceStatus::PRESENT, AttendanceSource::MANUAL);

        $cell = dminCell($tenant, $employee, $day);

        expect(dminOvertime($cell))->toBe($saturday);
    })->with([
        'before the date' => ['before', []],
        'after the date' => ['after', ['rest_day' => 210]],
    ]);
});

/** The cell's missed minutes, or the expected figure itself when the case does not pin it (null). */
function dminMissedOf(array $cell, ?int $expected): int|string|null
{
    return $expected === null ? null : ($cell['missed_minutes'] ?? 'absent');
}

describe('the lead\'s rulings of 2026-12-02 (R4a, R2a, R6a)', function () {
    it('R4a: an open record closes the gap before it, adds 0 and has share 0, and the figure does not jump when it closes', function () {
        ['tenant' => $tenant, 'employee' => $employee, 's1' => $s1] = dminWorld();
        $day = DMIN_WEEKDAY['after'];
        dminRecord($tenant, $employee, $s1, $day, '08:30', '12:00', AttendanceStatus::EARLY_LEAVE);
        $open = dminRecord($tenant, $employee, $s1, $day, '15:31', null, AttendanceStatus::LATE);

        $cell = dminCell($tenant, $employee, $day);
        expect($cell['worked_minutes'])->toBe(210)
            ->and($cell['late_minutes'])->toBe(0)
            ->and($cell['early_minutes'])->toBe(0)
            ->and($cell['missed_minutes'])->toBe(151);

        $open->update(['check_out' => dminAt($day, '17:30'), 'status' => AttendanceStatus::PRESENT]);
        $cell = dminCell($tenant, $employee, $day);
        expect($cell['worked_minutes'])->toBe(329)
            ->and($cell['missed_minutes'])->toBe(151);
    });

    it('R2a: a split shift\'s missed minutes leave out the scheduled gap and a late return', function () {
        ['tenant' => $tenant, 'employee' => $employee] = dminWorld();
        $sp1 = dminSplit($tenant);
        $day = DMIN_WEEKDAY['after'];
        dminRecord($tenant, $employee, $sp1, $day, '08:00', '18:00');
        dminRecord($tenant, $employee, $sp1, $day, '18:30', '20:00', AttendanceStatus::PRESENT, AttendanceSource::MANUAL);
        expect(dminCell($tenant, $employee, $day)['missed_minutes'])->toBe(0);
    });

    it('R6a: the clip reaches minutes, overtime and share, and the entry takes its own break from its own shift', function () {
        ['tenant' => $tenant, 'employee' => $employee] = dminWorld();
        $night = Shift::factory()->create([
            'tenant_id' => $tenant->id, 'name' => 'S5', 'start_time' => '22:00', 'end_time' => '06:00',
            'crosses_midnight' => true, 'working_days' => '1,2,3,4,5',
        ]);
        dminRecord($tenant, $employee, $night, DMIN_FRIDAY['after'], '22:00', '+1 06:30');
        dminRecord($tenant, $employee, $night, DMIN_SATURDAY['after'], '06:00', '10:00', AttendanceStatus::PRESENT, AttendanceSource::MANUAL);

        $cell = dminCell($tenant, $employee, DMIN_SATURDAY['after']);

        expect(dminOvertime($cell))->toBe(['rest_day' => 210])
            ->and($cell['worked_minutes'])->toBe(150);
    });
});

describe('the lead\'s rulings of 2026-12-04 (R3b for one record, R3e)', function () {
    /** SP1 with a 30 minute break (fixture SP6). */
    function dminSplitWithBreak(Tenant $tenant): Shift
    {
        return Shift::factory()->create([
            'tenant_id' => $tenant->id, 'name' => 'SP6', 'start_time' => '08:00', 'end_time' => '18:00',
            'split_out_time' => '12:00', 'split_in_time' => '14:00', 'grace_minutes' => 10,
            'early_departure_minutes' => 15, 'break_minutes' => 30, 'working_days' => '1,2,3,4,5',
        ]);
    }

    it('R3e: a gap between two morning sessions is credited to the break, the late return is not', function () {
        ['tenant' => $tenant, 'employee' => $employee] = dminWorld();
        $sp6 = dminSplitWithBreak($tenant);
        $day = DMIN_WEEKDAY['after'];
        dminRecord($tenant, $employee, $sp6, $day, '08:00', '10:00');
        dminRecord($tenant, $employee, $sp6, $day, '10:20', '12:00', AttendanceStatus::PRESENT, AttendanceSource::MANUAL);
        dminRecord($tenant, $employee, $sp6, $day, '14:30', '18:00', AttendanceStatus::LATE, AttendanceSource::MANUAL);

        $cell = dminCell($tenant, $employee, $day);

        expect($cell['worked_minutes'])->toBe(420)->and($cell['late_minutes'])->toBe(30);
    });

    it('R3e: a closed morning and an afternoon still open read 210 and not settled, then 420 when it closes', function () {
        ['tenant' => $tenant, 'employee' => $employee] = dminWorld();
        $sp6 = dminSplitWithBreak($tenant);
        $day = DMIN_WEEKDAY['after'];
        dminRecord($tenant, $employee, $sp6, $day, '08:00', '12:00');
        $open = dminRecord($tenant, $employee, $sp6, $day, '14:30', null, AttendanceStatus::LATE, AttendanceSource::MANUAL);

        $cell = dminCell($tenant, $employee, $day);
        expect($cell['worked_minutes'])->toBe(210)->and($cell['late_minutes'])->toBe(30)->and($cell['early_minutes'])->toBe(0);

        $open->update(['check_out' => dminAt($day, '18:00')]);
        expect(dminCell($tenant, $employee, $day)['worked_minutes'])->toBe(420);
    });
});

describe('the split-shift day (R3f, R3g, R2d, R3h; ruled 2026-12-04)', function () {
    /**
     * One input, two shapes: ONE record with the away times as breaks, or one record per session. Early is 0 in
     * every case. Figures: worked on SP1 and on SP6 (a 30 minute break), late, missed.
     *
     * @return array<string, array{in: string, out: string, away: list<array{0: string, 1: string}>, arrivalLate: bool, returnLate: bool, w1: int, w6: int, late: int, missed: int}>
     */
    function dminSplitShapes(): array
    {
        return [
            'on time' => ['in' => '08:00', 'out' => '18:00', 'away' => [['12:00', '14:00']], 'arrivalLate' => false, 'returnLate' => false, 'w1' => 480, 'w6' => 450, 'late' => 0, 'missed' => 0],
            'back 14:30' => ['in' => '08:00', 'out' => '18:00', 'away' => [['12:00', '14:30']], 'arrivalLate' => false, 'returnLate' => true, 'w1' => 450, 'w6' => 420, 'late' => 30, 'missed' => 30],
            'back 14:08, within grace' => ['in' => '08:00', 'out' => '18:00', 'away' => [['12:00', '14:08']], 'arrivalLate' => false, 'returnLate' => false, 'w1' => 472, 'w6' => 442, 'late' => 0, 'missed' => 0],
            'out 11:30, back 14:00' => ['in' => '08:00', 'out' => '18:00', 'away' => [['11:30', '14:00']], 'arrivalLate' => false, 'returnLate' => false, 'w1' => 450, 'w6' => 420, 'late' => 0, 'missed' => 0],
            'out 11:30, back 14:30' => ['in' => '08:00', 'out' => '18:00', 'away' => [['11:30', '14:30']], 'arrivalLate' => false, 'returnLate' => true, 'w1' => 420, 'w6' => 390, 'late' => 30, 'missed' => 30],
            'away 11:30 to 13:00 and 13:30 to 14:20' => ['in' => '08:00', 'out' => '18:00', 'away' => [['11:30', '13:00'], ['13:30', '14:20']], 'arrivalLate' => false, 'returnLate' => false, 'w1' => 430, 'w6' => 400, 'late' => 0, 'missed' => 0],
            'in 08:30, back 14:30' => ['in' => '08:30', 'out' => '18:00', 'away' => [['12:00', '14:30']], 'arrivalLate' => true, 'returnLate' => true, 'w1' => 420, 'w6' => 390, 'late' => 60, 'missed' => 60],
            'in 08:30, back 14:08' => ['in' => '08:30', 'out' => '18:00', 'away' => [['12:00', '14:08']], 'arrivalLate' => true, 'returnLate' => false, 'w1' => 442, 'w6' => 412, 'late' => 30, 'missed' => 30],
            'in 08:30, out 11:30, back 14:00' => ['in' => '08:30', 'out' => '18:00', 'away' => [['11:30', '14:00']], 'arrivalLate' => true, 'returnLate' => false, 'w1' => 420, 'w6' => 390, 'late' => 30, 'missed' => 30],
            'session into the gap, out 12:30, back 14:30' => ['in' => '08:00', 'out' => '18:00', 'away' => [['12:30', '14:30']], 'arrivalLate' => false, 'returnLate' => true, 'w1' => 450, 'w6' => 420, 'late' => 30, 'missed' => 30],
            'session into the gap, out 13:00, back 14:30' => ['in' => '08:00', 'out' => '18:00', 'away' => [['13:00', '14:30']], 'arrivalLate' => false, 'returnLate' => true, 'w1' => 450, 'w6' => 420, 'late' => 30, 'missed' => 30],
        ];
    }

    /** @param  array<string, mixed>  $s */
    function dminSplitDay(Tenant $tenant, Employee $employee, Shift $shift, string $day, array $s, bool $oneRecord, ?AttendanceStatus $stored = null): void
    {
        $status = fn (bool $late): AttendanceStatus => $stored ?? ($late ? AttendanceStatus::LATE : AttendanceStatus::PRESENT);
        if ($oneRecord) {
            $record = dminRecord($tenant, $employee, $shift, $day, $s['in'], $s['out'], $status($s['arrivalLate'] || $s['returnLate']));
            $breaks = [];
            foreach ($s['away'] as [$out, $in]) {
                $breaks[] = ['type' => 'out', 'at' => dminAt($day, $out)->toIso8601String()];
                $breaks[] = ['type' => 'in', 'at' => dminAt($day, $in)->toIso8601String()];
            }
            $record->update(['metadata' => ['breaks' => $breaks]]);

            return;
        }
        $starts = [$s['in'], ...array_map(fn (array $a): string => $a[1], $s['away'])];
        $ends = [...array_map(fn (array $a): string => $a[0], $s['away']), $s['out']];
        foreach ($starts as $i => $start) {
            $late = ($i === 0 && $s['arrivalLate']) || ($i === count($starts) - 1 && $s['returnLate']);
            dminRecord($tenant, $employee, $shift, $day, $start, $ends[$i], $status($late), AttendanceSource::MANUAL);
        }
    }

    it('reads the same worked, late and missed minutes for one record and for one record per session, on SP1 and SP6', function (string $shape, bool $oneRecord, bool $withBreak) {
        $s = dminSplitShapes()[$shape];
        ['tenant' => $tenant, 'employee' => $employee] = dminWorld();
        $shift = $withBreak ? dminSplitWithBreak($tenant) : dminSplit($tenant);
        $day = DMIN_WEEKDAY['after'];
        dminSplitDay($tenant, $employee, $shift, $day, $s, $oneRecord);

        $cell = dminCell($tenant, $employee, $day);

        expect($cell['worked_minutes'])->toBe($withBreak ? $s['w6'] : $s['w1'])
            ->and($cell['late_minutes'])->toBe($s['late'])
            ->and($cell['early_minutes'])->toBe(0)
            ->and($cell['missed_minutes'])->toBe($s['missed']);
    })->with(function () {
        foreach (array_keys(dminSplitShapes()) as $shape) {
            foreach ([['one record', true], ['one record per session', false]] as [$how, $one]) {
                foreach ([['SP1', false], ['SP6', true]] as [$name, $withBreak]) {
                    yield "$shape, $how, $name" => [$shape, $one, $withBreak];
                }
            }
        }
    });

    it('reads a late return from the times whatever the stored status, for one record (R3h)', function () {
        ['tenant' => $tenant, 'employee' => $employee] = dminWorld();
        $sp1 = dminSplit($tenant);
        $day = DMIN_WEEKDAY['after'];
        dminSplitDay($tenant, $employee, $sp1, $day, dminSplitShapes()['back 14:30'], true, AttendanceStatus::PRESENT);

        $cell = dminCell($tenant, $employee, $day);

        expect($cell['late_minutes'])->toBe(30)->and($cell['missed_minutes'])->toBe(30)->and($cell['worked_minutes'])->toBe(450);
    });

    it('reads an afternoon-only arrival at 14:20 as late 20, not 40, worked 220 (SP1) or 190 (SP6)', function (bool $withBreak, int $worked) {
        ['tenant' => $tenant, 'employee' => $employee] = dminWorld();
        $shift = $withBreak ? dminSplitWithBreak($tenant) : dminSplit($tenant);
        $day = DMIN_WEEKDAY['after'];
        dminRecord($tenant, $employee, $shift, $day, '14:20', '18:00', AttendanceStatus::LATE);

        $cell = dminCell($tenant, $employee, $day);

        expect($cell['late_minutes'])->toBe(20)->and($cell['missed_minutes'])->toBe(20)->and($cell['worked_minutes'])->toBe($worked);
    })->with(['SP1' => [false, 220], 'SP6' => [true, 190]]);

    it('does not credit the stretch from an open check-in to the break on a split shift (R3g, amends AR-MIN-14)', function (string $second, int $worked) {
        ['tenant' => $tenant, 'employee' => $employee] = dminWorld();
        $sp6 = dminSplitWithBreak($tenant);
        $day = DMIN_WEEKDAY['after'];
        dminRecord($tenant, $employee, $sp6, $day, '08:00', null);
        dminRecord($tenant, $employee, $sp6, $day, $second, '18:00', AttendanceStatus::PRESENT, AttendanceSource::MANUAL);

        expect(dminCell($tenant, $employee, $day)['worked_minutes'])->toBe($worked);
    })->with([['14:00', 210], ['14:30', 180]]);
});

describe('R3f: for one record the return is the instant the engine reads', function () {
    it('gives the same late return as AttendanceEngine::lateReturnMinutes when it is past the grace, and none within it', function (string $shape) {
        $s = dminSplitShapes()[$shape];
        ['tenant' => $tenant, 'employee' => $employee] = dminWorld();
        $sp1 = dminSplit($tenant);
        $day = DMIN_WEEKDAY['after'];
        dminSplitDay($tenant, $employee, $sp1, $day, $s, true);
        $record = AttendanceRecord::query()->where('employee_id', $employee->id)->with('shift')->firstOrFail();
        $engine = app(AttendanceEngine::class)->lateReturnMinutes($record, 'Africa/Addis_Ababa');
        $arrival = $s['arrivalLate'] ? 30 : 0;

        expect(dminCell($tenant, $employee, $day)['late_minutes'] - $arrival)->toBe($s['returnLate'] ? $engine : 0);
    })->with(array_keys(dminSplitShapes()));
});

describe('the third review (R3i an open rejoined record, R4c the open check-in stretch; ruled 2026-12-04)', function () {
    /** @return array{0: array<string, mixed>, 1: bool} the day's cell and whether the day is settled */
    function dminCellAndSettled(Tenant $tenant, Employee $employee, string $day): array
    {
        $records = AttendanceRecord::query()->where('employee_id', $employee->id)->with('shift')->get();
        $settled = app(DayMinutes::class)->read($records, 'Africa/Addis_Ababa', false)['settled'];

        return [dminCell($tenant, $employee, $day), $settled];
    }

    it('R3i: an open record back from the gap at 14:30 reads late 30, missed 30, worked 0, then 450 when it closes, with no jump in late or missed', function () {
        ['tenant' => $tenant, 'employee' => $employee] = dminWorld();
        $sp1 = dminSplit($tenant);
        $day = DMIN_WEEKDAY['after'];
        $record = dminRecord($tenant, $employee, $sp1, $day, '08:00', null, AttendanceStatus::LATE);
        $record->update(['metadata' => ['breaks' => [
            ['type' => 'out', 'at' => dminAt($day, '12:00')->toIso8601String()],
            ['type' => 'in', 'at' => dminAt($day, '14:30')->toIso8601String()],
        ]]]);

        [$cell, $settled] = dminCellAndSettled($tenant, $employee, $day);
        expect($cell['worked_minutes'])->toBe(0)->and($cell['late_minutes'])->toBe(30)->and($cell['early_minutes'])->toBe(0)
            ->and($cell['missed_minutes'])->toBe(30)->and($settled)->toBeFalse();

        $record->update(['check_out' => dminAt($day, '18:00')]);
        [$cell, $settled] = dminCellAndSettled($tenant, $employee, $day);
        expect($cell['worked_minutes'])->toBe(450)->and($cell['late_minutes'])->toBe(30)->and($cell['missed_minutes'])->toBe(30)->and($settled)->toBeTrue();
    });

    it('R4c: an open check-in at 08:00 followed by 14:30 to 18:00 reads worked 180, late 0, early 0, missed 0, not settled', function () {
        ['tenant' => $tenant, 'employee' => $employee] = dminWorld();
        $sp6 = dminSplitWithBreak($tenant);
        $day = DMIN_WEEKDAY['after'];
        dminRecord($tenant, $employee, $sp6, $day, '08:00', null);
        dminRecord($tenant, $employee, $sp6, $day, '14:30', '18:00', AttendanceStatus::LATE, AttendanceSource::MANUAL);

        [$cell, $settled] = dminCellAndSettled($tenant, $employee, $day);

        expect($cell['worked_minutes'])->toBe(180)->and($cell['late_minutes'])->toBe(0)->and($cell['early_minutes'])->toBe(0)
            ->and($cell['missed_minutes'])->toBe(0)->and($settled)->toBeFalse();
    });
});
