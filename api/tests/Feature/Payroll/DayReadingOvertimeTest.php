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

/** A record whose check-out may fall on another calendar day than its check-in; `$out` is null for an open one. */
function dayRecordAcross(Tenant $tenant, Employee $employee, ?Shift $shift, string $date, string $inDay, string $in, ?string $outDay, ?string $out, AttendanceSource $source = AttendanceSource::WEB): AttendanceRecord
{
    return AttendanceRecord::factory()->create([
        'tenant_id' => $tenant->id,
        'employee_id' => $employee->id,
        'shift_id' => $shift?->id,
        'date' => $date,
        'check_in' => dayAt($inDay, $in),
        'check_out' => $out === null ? null : dayAt($outDay ?? $inDay, $out),
        'status' => AttendanceStatus::PRESENT,
        'source' => $source,
    ]);
}

describe('records handed in in an order the query does not promise (mutation survivors, overtime group)', function () {
    it('groups the records of one date by their check-in, not by the order they come in (AR-OT-14)', function () {
        ['tenant' => $tenant, 'employee' => $employee, 's1' => $s1] = dayWorld();
        dayRecord($tenant, $employee, $s1, '2027-01-13', '19:00', '20:00');
        dayRecord($tenant, $employee, $s1, '2027-01-13', '18:00', '18:30');

        $tally = dayTally($tenant, $employee, '2027-01-13', '2027-01-13');

        expect($tally['buckets']['normal'])->toBe(90)
            ->and($tally['skipped'])->toBe([]);
    });

    it('reads a Tuesday record from the Monday night record whichever was handed in first (AR-MIN-17)', function () {
        ['tenant' => $tenant, 'employee' => $employee, 's1' => $s1] = dayWorld();
        $tuesday = dayRecord($tenant, $employee, $s1, '2027-01-12', '01:00', '03:00');
        $monday = dayRecordAcross($tenant, $employee, $s1, '2027-01-11', '2027-01-11', '08:30', '2027-01-12', '02:00');

        $tally = dayTally($tenant, $employee, '2027-01-11', '2027-01-12');

        expect($tally['buckets']['normal'])->toBe(270)
            ->and($tally['buckets']['night'])->toBe(240)
            ->and($tally['clipped'])->toBe([['record' => $tuesday->public_id, 'kept' => $monday->public_id, 'date' => '2027-01-12']])
            ->and($tally['skipped'])->toBe([]);
    });

    it('reads a record from the latest check-out of every earlier date, not the last record handed in (AR-MIN-17)', function () {
        ['tenant' => $tenant, 'employee' => $employee, 's1' => $s1] = dayWorld();
        dayRecord($tenant, $employee, $s1, '2027-01-10', '08:00', '17:00');
        $night = dayRecordAcross($tenant, $employee, $s1, '2027-01-11', '2027-01-11', '22:00', '2027-01-12', '07:00');
        dayRecord($tenant, $employee, $s1, '2027-01-11', '08:00', '12:00');
        $tuesday = dayRecord($tenant, $employee, $s1, '2027-01-12', '06:00', '10:00');

        $tally = dayTally($tenant, $employee, '2027-01-10', '2027-01-12');

        expect($tally['clipped'])->toBe([['record' => $tuesday->public_id, 'kept' => $night->public_id, 'date' => '2027-01-12']]);
    });

    it('lists the passed-over records by check-in, whatever order they were created in (AR-OT-15)', function () {
        ['tenant' => $tenant, 'employee' => $employee, 's1' => $s1] = dayWorld();
        $late = dayRecord($tenant, $employee, $s1, '2027-01-13', '10:00', '11:00', AttendanceSource::MANUAL);
        $early = dayRecord($tenant, $employee, $s1, '2027-01-13', '08:00', '09:00', AttendanceSource::MANUAL);
        $carrier = dayRecord($tenant, $employee, $s1, '2027-01-13', '07:30', '12:00', AttendanceSource::MANUAL);

        $tally = dayTally($tenant, $employee, '2027-01-13', '2027-01-13');

        expect($tally['skipped'])->toBe([
            ['record' => $early->public_id, 'kept' => $carrier->public_id, 'date' => '2027-01-13'],
            ['record' => $late->public_id, 'kept' => $carrier->public_id, 'date' => '2027-01-13'],
        ]);
    });
});

describe('records the method itself leaves out (guards no caller reaches today)', function () {
    it('does not treat an open record of an earlier reading as overlapping a record of the day reading', function () {
        ['tenant' => $tenant, 'employee' => $employee, 's1' => $s1] = dayWorld();
        dayRecordAcross($tenant, $employee, $s1, '2026-12-31', '2026-12-31', '22:00', null, null);
        dayRecord($tenant, $employee, $s1, '2027-01-01', '08:30', '17:30');

        $tally = dayTally($tenant, $employee, '2026-12-28', '2027-01-03');

        expect($tally['old_dates'])->toBe([]);
    });

    it('pays nothing for a record with a check-out and no check-in, and does not throw', function () {
        ['tenant' => $tenant, 'employee' => $employee, 's1' => $s1] = dayWorld();
        $record = dayRecord($tenant, $employee, $s1, '2027-01-13', '08:30', '17:30');
        $record->forceFill(['check_in' => null])->saveQuietly();

        $tally = dayTally($tenant, $employee, '2027-01-13', '2027-01-13');

        expect(array_sum($tally['buckets']))->toBe(0);
    });
});

describe('a later-dated record with nothing left after the clip (AR-MIN-20, Implemented)', function () {
    // Pins AR-MIN-20, ruled 2026-12-05 by the development session at the owner's instruction "decide for me" (no accountant has
    // signed): a record that ends at or before the earlier record's check-out has nothing left to read, so it is listed with the
    // records passed over, which is how HR sees it, and not with the ones read from an earlier check-out. cross_date_overlap marks
    // only a pair whose clip leaves minutes (AR-MIN-17).
    it('lists it as passed over and not as clipped', function () {
        ['tenant' => $tenant, 'employee' => $employee, 's1' => $s1] = dayWorld();
        $monday = dayRecordAcross($tenant, $employee, $s1, '2027-01-11', '2027-01-11', '22:00', '2027-01-12', '07:00');
        $entry = dayRecordAcross($tenant, $employee, $s1, '2027-01-12', '2027-01-12', '06:00', '2027-01-12', '07:00', AttendanceSource::MANUAL);

        $tally = dayTally($tenant, $employee, '2027-01-11', '2027-01-12');

        expect($tally['skipped'])->toBe([['record' => $entry->public_id, 'kept' => $monday->public_id, 'date' => '2027-01-12']])
            ->and($tally['clipped'])->toBe([]);
    });

    it('does the same for one that ends inside the earlier record', function () {
        ['tenant' => $tenant, 'employee' => $employee, 's1' => $s1] = dayWorld();
        $monday = dayRecordAcross($tenant, $employee, $s1, '2027-01-11', '2027-01-11', '22:00', '2027-01-12', '07:00');
        $entry = dayRecordAcross($tenant, $employee, $s1, '2027-01-12', '2027-01-12', '06:00', '2027-01-12', '06:30', AttendanceSource::MANUAL);

        $tally = dayTally($tenant, $employee, '2027-01-11', '2027-01-12');

        expect($tally['skipped'])->toBe([['record' => $entry->public_id, 'kept' => $monday->public_id, 'date' => '2027-01-12']])
            ->and($tally['clipped'])->toBe([]);
    });
});

it('does not read a record from an earlier date whose check-out is exactly its check-in (AR-OT-07, AR-MIN-17)', function () {
    ['tenant' => $tenant, 'employee' => $employee, 's1' => $s1] = dayWorld();
    dayRecordAcross($tenant, $employee, $s1, '2027-01-11', '2027-01-11', '22:00', '2027-01-12', '06:30');
    dayRecordAcross($tenant, $employee, $s1, '2027-01-12', '2027-01-12', '06:30', '2027-01-12', '10:00', AttendanceSource::MANUAL);

    $tally = dayTally($tenant, $employee, '2027-01-11', '2027-01-12');

    expect($tally['clipped'])->toBe([])
        ->and($tally['skipped'])->toBe([]);
});

describe('which earlier record a clipped record names when two end at the same minute (AR-MIN-21)', function () {
    // A1 Monday 22:00 to Tuesday 07:00, A2 Monday 23:00 to Tuesday 07:00, C Tuesday 06:00 to 10:00.
    function tiedMonday(bool $a2First, string $a1In = '22:00'): array
    {
        ['tenant' => $tenant, 'employee' => $employee, 's1' => $s1] = dayWorld();
        $make = fn (string $in) => dayRecordAcross($tenant, $employee, $s1, '2027-01-11', '2027-01-11', $in, '2027-01-12', '07:00');
        if ($a2First) {
            $a2 = $make('23:00');
            $a1 = $make($a1In);
        } else {
            $a1 = $make($a1In);
            $a2 = $make('23:00');
        }
        $c = dayRecord($tenant, $employee, $s1, '2027-01-12', '06:00', '10:00');

        return [dayTally($tenant, $employee, '2027-01-11', '2027-01-12'), $a1, $a2, $c];
    }

    it('names the record with the earliest check-in', function () {
        [$tally, $a1, , $c] = tiedMonday(false);

        expect($tally['clipped'])->toBe([['record' => $c->public_id, 'kept' => $a1->public_id, 'date' => '2027-01-12']]);
    });

    it('names the record with the earliest check-in even when it has the higher id', function () {
        [$tally, $a1, $a2, $c] = tiedMonday(true);

        expect($a2->id)->toBeLessThan($a1->id)
            ->and($tally['clipped'])->toBe([['record' => $c->public_id, 'kept' => $a1->public_id, 'date' => '2027-01-12']]);
    });

    it('names the lowest id when check-in and check-out are both equal', function () {
        [$tally, $a1, $a2, $c] = tiedMonday(true, '23:00');

        expect($a2->id)->toBeLessThan($a1->id)
            ->and($tally['clipped'])->toBe([['record' => $c->public_id, 'kept' => $a2->public_id, 'date' => '2027-01-12']]);
    });
});
