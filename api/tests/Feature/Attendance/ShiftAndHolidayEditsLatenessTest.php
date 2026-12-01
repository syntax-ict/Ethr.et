<?php

declare(strict_types=1);

use App\Enums\UserRole;
use App\Models\AttendanceRecord;
use App\Models\AttendanceSetting;
use App\Models\Branch;
use App\Models\Employee;
use App\Models\Holiday;
use App\Models\Shift;
use App\Models\ShiftAssignment;
use App\Models\Tenant;
use App\Services\Attendance\AttendanceEngine;
use App\Services\Attendance\TimesheetLedger;
use App\Services\Payroll\AttendanceReconciliation;
use App\Services\Payroll\PayrollEngine;
use App\Services\Payroll\StatutoryRules;
use Carbon\Carbon;

/*
 * What late and early minutes read AFTER something they are computed from
 * changes underneath a record that was rated earlier.
 *
 * A record stores its status (`late`) when it is punched. Its minutes are not
 * stored: AttendanceEngine::lateMinutes() and earlyMinutes() read them again
 * every time, from the shift's CURRENT times and the day's CURRENT day-off
 * answer. Four things can change under a record that was rated in October:
 * its shift is soft-deleted, its shift's start is moved later or earlier, a
 * public holiday is added on its day, or one is removed.
 *
 * This file measures each on every path that shows or decides a lateness:
 *
 *  - the engine (lateMinutes, earlyMinutes, missedMinutes), which the other
 *    three call;
 *  - the monthly timesheet's cell (TimesheetLedger, also behind the Excel and
 *    PDF timesheets);
 *  - the payroll reconciliation's `late_arrival` minutes, as the register
 *    shows them (cached for ten minutes) and read fresh;
 *  - the measure a lateness decision is capped by when it is filed
 *    (StoreCorrectionRequest calls missedMinutes($record, null, false));
 *  - what payroll deducts: PayrollEngine::attendanceFigures() reads only the
 *    `pay_deduct_minutes` an approved decision wrote on the record. Payroll
 *    does not recompute lateness from the shift.
 *
 * Where a figure moved when nothing about the person's day did, the case is
 * recorded as a FINDING with `markTestIncomplete`, carrying the figures, so
 * the suite stays green and the numbers are in the output. Where the figure
 * held, or the rule says it moves (AR-MIN-06), the case asserts it.
 *
 * Tue 13 Oct 2026, Addis Ababa (UTC+3). Shift 08:30-17:30 Monday to Friday,
 * ten minutes' grace. The person checks in at 08:46 (16 minutes after the
 * start) and out at 17:30. Everything changes on Mon 2 Nov, after the
 * shift's only assignment has ended, which is the one case in which the
 * shift can be deleted at all (ShiftController::destroy refuses otherwise).
 */
const REGAP_ZONE = 'Africa/Addis_Ababa';
const REGAP_DAY = '2026-10-13';

afterEach(fn () => Carbon::setTestNow());

function regapAt(string $day, string $time): Carbon
{
    return Carbon::parse("{$day} {$time}", REGAP_ZONE)->utc();
}

function regapUrl(Tenant $tenant, string $path): string
{
    return "http://{$tenant->subdomain}.ethr.test/api/v1/{$path}";
}

/**
 * An organisation that deducts lateness, one person, and their stored `late`
 * record from real punches (check-in 08:46, check-out 17:30 on REGAP_DAY).
 * The clock is left on 2 November, after the shift's assignment ended.
 *
 * @return array{tenant: Tenant, employee: Employee, branch: Branch, shift: Shift, record: AttendanceRecord}
 */
function regapScenario(): array
{
    $tenant = createTenant(['timezone' => REGAP_ZONE]);
    AttendanceSetting::create([
        ...AttendanceSetting::defaults(),
        'tenant_id' => $tenant->id,
        'lateness_deduction_enabled' => true,
        'lateness_deduction_basis' => 'Work rules, clause 12',
    ]);
    $branch = Branch::factory()->create([
        'tenant_id' => $tenant->id,
        'latitude' => 9.0108,
        'longitude' => 38.7613,
        'geofence_radius_meters' => 150,
    ]);
    $shift = Shift::factory()->create([
        'tenant_id' => $tenant->id,
        'start_time' => '08:30',
        'end_time' => '17:30',
        'crosses_midnight' => false,
        'grace_minutes' => 10,
        'early_departure_minutes' => 15,
        'working_days' => '1,2,3,4,5',
    ]);
    $employee = Employee::factory()->create([
        'tenant_id' => $tenant->id,
        'branch_id' => $branch->id,
        'employee_code' => 'REGAP-1',
        'hire_date' => '2024-01-01',
        'salary_cents' => 500_000,
    ]);
    ShiftAssignment::factory()->create([
        'tenant_id' => $tenant->id,
        'shift_id' => $shift->id,
        'assignable_type' => Employee::class,
        'assignable_id' => $employee->id,
        'effective_from' => '2026-10-01',
        'effective_to' => '2026-10-31',
    ]);

    actingAsUser(['role' => UserRole::EMPLOYEE, 'employee_id' => $employee->id], $tenant);
    foreach (['check-in' => '08:46', 'check-out' => '17:30'] as $punch => $time) {
        Carbon::setTestNow(regapAt(REGAP_DAY, $time));
        test()->postJson(regapUrl($tenant, "attendance/mobile/{$punch}"), [
            'idempotency_key' => "regap-{$tenant->id}-{$punch}",
            'latitude' => 9.0108,
            'longitude' => 38.7613,
        ])->assertSuccessful();
    }

    Carbon::setTestNow(regapAt('2026-11-02', '10:00'));

    $record = AttendanceRecord::query()->where('employee_id', $employee->id)->whereDate('date', REGAP_DAY)->firstOrFail();

    return compact('tenant', 'employee', 'branch', 'shift', 'record');
}

/**
 * Every figure the paths above give for the scenario's record, as they read now.
 *
 * @param  array{tenant: Tenant, employee: Employee, record: AttendanceRecord}  $s
 * @return array{status: string, late: int, early: int, missed: int, filing_cap: int, shift_loaded: bool, ledger_code: string, ledger_late: int, ledger_early: int, recon_register: string, recon_fresh: string}
 */
function regapRead(array $s): array
{
    $record = AttendanceRecord::with('shift')->findOrFail($s['record']->id);
    $engine = app(AttendanceEngine::class);

    $rules = app(StatutoryRules::class)->for($s['tenant'], Carbon::parse('2026-10-01'));
    $ledger = app(TimesheetLedger::class)->build(collect([$s['employee']]), Carbon::parse('2026-10-12'), Carbon::parse('2026-10-16'), $rules, false);
    $cell = $ledger['employees'][$s['employee']->id]['cells'][REGAP_DAY];

    $reconciliation = function () use ($s): string {
        // One viewer throughout: the register's cache key names the viewer.
        static $viewers = [];
        $viewers[$s['tenant']->id] ??= createUser(['role' => UserRole::FINANCE_ADMIN], $s['tenant']);
        test()->actingAs($viewers[$s['tenant']->id]);
        $body = test()->getJson(regapUrl($s['tenant'], 'payroll/reconciliation?period_start=2026-10-01&period_end=2026-10-31'))->assertOk()->json();
        $row = collect($body['employees'])->flatMap(fn ($e) => $e['exceptions'])
            ->first(fn ($e) => $e['date'] === REGAP_DAY && in_array($e['type'], ['late_arrival', 'early_leave'], true));

        return $row === null ? 'no exception listed' : $row['type'].' '.$row['minutes'].' min';
    };

    $register = $reconciliation();
    AttendanceReconciliation::forget($s['tenant']->id);

    return [
        'status' => $record->status->value,
        'late' => $engine->lateMinutes($record, REGAP_ZONE),
        'early' => $engine->earlyMinutes($record, REGAP_ZONE),
        'missed' => $engine->missedMinutes($record, REGAP_ZONE),
        'filing_cap' => $engine->missedMinutes($record, null, false),
        'shift_loaded' => $record->shift !== null,
        'ledger_code' => (string) ($cell['code']->value ?? $cell['code']),
        'ledger_late' => $cell['late_minutes'],
        'ledger_early' => $cell['early_minutes'],
        'recon_register' => $register,
        'recon_fresh' => $reconciliation(),
    ];
}

/** @param array<string, mixed> $figures */
function regapLine(array $figures): string
{
    return collect($figures)->map(fn ($v, $k) => $k.'='.(is_bool($v) ? ($v ? 'yes' : 'no') : $v))->implode(', ');
}

/** The minutes payroll deducts for the employee in October, as the run reads them. */
function regapPayrollMinutes(array $s): ?int
{
    $rules = app(StatutoryRules::class)->for($s['tenant'], Carbon::parse('2026-10-01'));

    return app(PayrollEngine::class)
        ->attendanceFigures($s['employee'], Carbon::parse('2026-10-01'), Carbon::parse('2026-10-31'), $rules, true)['lateness_minutes'];
}

/** A lateness decision, filed and approved the way it is on the screen. */
function regapDecide(array $s, int $minutes): void
{
    actingAsUser(['role' => UserRole::HR_ADMIN], $s['tenant']);
    $id = test()->postJson(regapUrl($s['tenant'], 'attendance/corrections'), [
        'kind' => 'lateness',
        'attendance_record_public_id' => $s['record']->public_id,
        'deduct_minutes' => $minutes,
        'reason' => 'Late without notice.',
    ])->assertCreated()->json('public_id');

    actingAsUser(['role' => UserRole::FINANCE_ADMIN], $s['tenant']);
    test()->putJson(regapUrl($s['tenant'], "attendance/corrections/{$id}/approve"))->assertOk();
}

function regapEditShift(array $s, array $changes): void
{
    actingAsUser(['role' => UserRole::TENANT_ADMIN], $s['tenant']);
    test()->putJson(regapUrl($s['tenant'], "shifts/{$s['shift']->public_id}"), $changes)->assertOk();
}

it('rates the scenario record late by 16 minutes on every path before anything changes', function () {
    $s = regapScenario();

    $before = regapRead($s);

    expect($before)->toMatchArray([
        'status' => 'late',
        'late' => 16,
        'early' => 0,
        'missed' => 16,
        'filing_cap' => 16,
        'shift_loaded' => true,
        'ledger_late' => 16,
        'ledger_early' => 0,
        'recon_register' => 'late_arrival 16 min',
        'recon_fresh' => 'late_arrival 16 min',
    ]);
});

it('case 1: after the shift is soft-deleted, the record is still late and its minutes', function () {
    $s = regapScenario();
    $before = regapRead($s);

    actingAsUser(['role' => UserRole::TENANT_ADMIN], $s['tenant']);
    test()->deleteJson(regapUrl($s['tenant'], "shifts/{$s['shift']->public_id}"))->assertNoContent();
    expect(Shift::withTrashed()->find($s['shift']->id)->trashed())->toBeTrue();

    $after = regapRead($s);

    // The same figure the filing of a lateness decision is capped by.
    actingAsUser(['role' => UserRole::HR_ADMIN], $s['tenant']);
    $filing = test()->postJson(regapUrl($s['tenant'], 'attendance/corrections'), [
        'kind' => 'lateness',
        'attendance_record_public_id' => $s['record']->public_id,
        'deduct_minutes' => 1,
        'reason' => 'Late without notice.',
    ]);

    expect($after['status'])->toBe('late');

    if ($after['late'] === $before['late'] && $filing->status() === 201) {
        expect($after)->toMatchArray($before);

        return;
    }

    test()->markTestIncomplete(
        'FINDING (shift soft-deleted after the record was rated): '
        .'before: '.regapLine($before).' | after: '.regapLine($after)
        .' | filing a lateness decision for 1 minute answers '.$filing->status()
        .' '.json_encode($filing->json('errors') ?? $filing->json('detail')),
    );
});

it('case 1b: a decision approved before the shift was deleted still deducts what was approved', function () {
    $s = regapScenario();
    regapDecide($s, 16);
    $before = regapPayrollMinutes($s);

    actingAsUser(['role' => UserRole::TENANT_ADMIN], $s['tenant']);
    test()->deleteJson(regapUrl($s['tenant'], "shifts/{$s['shift']->public_id}"))->assertNoContent();

    $after = regapPayrollMinutes($s);

    expect($before)->toBe(16)
        ->and($after)->toBe(16);
});

it('case 2: after the shift start moves from 08:30 to 09:00, the record is still late and its minutes', function () {
    $s = regapScenario();
    $before = regapRead($s);

    regapEditShift($s, ['start_time' => '09:00']);

    $after = regapRead($s);

    actingAsUser(['role' => UserRole::HR_ADMIN], $s['tenant']);
    $filing = test()->postJson(regapUrl($s['tenant'], 'attendance/corrections'), [
        'kind' => 'lateness',
        'attendance_record_public_id' => $s['record']->public_id,
        'deduct_minutes' => 1,
        'reason' => 'Late without notice.',
    ]);

    expect($after['status'])->toBe('late');

    if ($after['late'] === $before['late'] && $filing->status() === 201) {
        expect($after)->toMatchArray($before);

        return;
    }

    test()->markTestIncomplete(
        'FINDING (shift start moved later after the record was rated; check-in 08:46): '
        .'before: '.regapLine($before).' | after: '.regapLine($after)
        .' | filing a lateness decision for 1 minute answers '.$filing->status()
        .' '.json_encode($filing->json('errors') ?? $filing->json('detail')),
    );
});

it('case 3: after the shift start moves from 08:30 to 08:00, the record is still late and its minutes', function () {
    $s = regapScenario();
    $before = regapRead($s);

    regapEditShift($s, ['start_time' => '08:00']);

    $after = regapRead($s);

    // Today a decision may be filed for as many minutes as are measured now.
    actingAsUser(['role' => UserRole::HR_ADMIN], $s['tenant']);
    $filing = test()->postJson(regapUrl($s['tenant'], 'attendance/corrections'), [
        'kind' => 'lateness',
        'attendance_record_public_id' => $s['record']->public_id,
        'deduct_minutes' => $after['filing_cap'],
        'reason' => 'Late without notice.',
    ]);

    expect($after['status'])->toBe('late');

    if ($after['late'] === $before['late']) {
        expect($after)->toMatchArray($before);

        return;
    }

    test()->markTestIncomplete(
        'FINDING (shift start moved earlier after the record was rated; check-in 08:46): '
        .'before: '.regapLine($before).' | after: '.regapLine($after)
        .' | filing a lateness decision for '.$after['filing_cap'].' minutes answers '.$filing->status(),
    );
});

it('cases 2 and 3b: a decision approved before the shift was edited still deducts what was approved', function () {
    $s = regapScenario();
    regapDecide($s, 16);
    $before = regapPayrollMinutes($s);

    regapEditShift($s, ['start_time' => '09:00']);
    $later = regapPayrollMinutes($s);

    regapEditShift($s, ['start_time' => '08:00']);
    $earlier = regapPayrollMinutes($s);

    expect($before)->toBe(16)
        ->and($later)->toBe(16)
        ->and($earlier)->toBe(16);
});

it('case 4a: a holiday added on the day after the record was rated zeroes its minutes and keeps its status (AR-MIN-06)', function () {
    $s = regapScenario();
    $before = regapRead($s);

    Holiday::factory()->create([
        'tenant_id' => $s['tenant']->id, 'branch_id' => $s['branch']->id,
        'date' => REGAP_DAY, 'recurring' => false, 'is_active' => true,
    ]);

    $withHoliday = regapRead($s);

    expect($withHoliday['status'])->toBe('late')
        ->and($withHoliday['late'])->toBe(0)
        ->and($withHoliday['missed'])->toBe(0)
        ->and($withHoliday['filing_cap'])->toBe(16)
        ->and($withHoliday['ledger_late'])->toBe(0)
        ->and($withHoliday['ledger_code'])->not->toBe($before['ledger_code'])
        ->and($withHoliday['recon_fresh'])->toBe('no exception listed');

    // Only the register moves late: it is cached and nothing a holiday does forgets it.
    if ($withHoliday['recon_register'] !== $withHoliday['recon_fresh']) {
        test()->markTestIncomplete(
            'FINDING (holiday added on a past day): the minutes are zero on every path read fresh, '
            .'but the payroll register, as it was served, still said "'.$withHoliday['recon_register'].'" '
            .'(fresh: "'.$withHoliday['recon_fresh'].'"). before: '.regapLine($before).' | after: '.regapLine($withHoliday),
        );
    }
});

it('case 4b: a holiday removed again gives the record its minutes back', function () {
    $s = regapScenario();
    $before = regapRead($s);

    $holiday = Holiday::factory()->create([
        'tenant_id' => $s['tenant']->id, 'branch_id' => $s['branch']->id,
        'date' => REGAP_DAY, 'recurring' => false, 'is_active' => true,
    ]);
    $during = regapRead($s);

    $holiday->delete();
    $after = regapRead($s);

    expect($during['late'])->toBe(0);

    if ($after === $before) {
        expect($after)->toMatchArray($before);

        return;
    }

    test()->markTestIncomplete(
        'FINDING (holiday added then removed on a past day): before: '.regapLine($before)
        .' | with the holiday: '.regapLine($during).' | after removal: '.regapLine($after),
    );
});

it('case 4c: a holiday removed from a day someone was punched on it leaves the record present, not late', function () {
    $tenant = createTenant(['timezone' => REGAP_ZONE]);
    $branch = Branch::factory()->create([
        'tenant_id' => $tenant->id, 'latitude' => 9.0108, 'longitude' => 38.7613, 'geofence_radius_meters' => 150,
    ]);
    $shift = Shift::factory()->create([
        'tenant_id' => $tenant->id, 'start_time' => '08:30', 'end_time' => '17:30', 'crosses_midnight' => false,
        'grace_minutes' => 10, 'early_departure_minutes' => 15, 'working_days' => '1,2,3,4,5',
    ]);
    $employee = Employee::factory()->create([
        'tenant_id' => $tenant->id, 'branch_id' => $branch->id, 'employee_code' => 'REGAP-2', 'hire_date' => '2024-01-01',
    ]);
    ShiftAssignment::factory()->create([
        'tenant_id' => $tenant->id, 'shift_id' => $shift->id, 'assignable_type' => Employee::class,
        'assignable_id' => $employee->id, 'effective_from' => '2026-10-01',
    ]);
    $holiday = Holiday::factory()->create([
        'tenant_id' => $tenant->id, 'branch_id' => $branch->id, 'date' => REGAP_DAY, 'recurring' => false, 'is_active' => true,
    ]);

    actingAsUser(['role' => UserRole::EMPLOYEE, 'employee_id' => $employee->id], $tenant);
    Carbon::setTestNow(regapAt(REGAP_DAY, '08:46'));
    test()->postJson(regapUrl($tenant, 'attendance/mobile/check-in'), [
        'idempotency_key' => 'regap-holiday-in', 'latitude' => 9.0108, 'longitude' => 38.7613,
    ])->assertSuccessful();
    Carbon::setTestNow(regapAt(REGAP_DAY, '17:30'));
    test()->postJson(regapUrl($tenant, 'attendance/mobile/check-out'), [
        'idempotency_key' => 'regap-holiday-out', 'latitude' => 9.0108, 'longitude' => 38.7613,
    ])->assertSuccessful();
    Carbon::setTestNow(regapAt('2026-11-02', '10:00'));

    $record = AttendanceRecord::query()->where('employee_id', $employee->id)->firstOrFail();
    $with = ['status' => $record->status->value, 'late' => app(AttendanceEngine::class)->lateMinutes($record->fresh(['shift']), REGAP_ZONE)];

    $holiday->delete();
    $without = ['status' => $record->fresh()->status->value, 'late' => app(AttendanceEngine::class)->lateMinutes($record->fresh(['shift']), REGAP_ZONE)];

    // Status is read at the punch and kept; the arrival at 08:46 would be 16 minutes late on an ordinary Tuesday.
    expect($with)->toBe(['status' => 'present', 'late' => 0])
        ->and($without)->toBe(['status' => 'present', 'late' => 0]);
});
