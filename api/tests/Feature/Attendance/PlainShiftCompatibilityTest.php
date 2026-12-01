<?php

declare(strict_types=1);

use App\Enums\AttendanceSource;
use App\Enums\AttendanceStatus;
use App\Models\AttendanceConflict;
use App\Models\AttendanceRecord;
use App\Models\AttendanceSetting;
use App\Models\Employee;
use App\Models\Shift;
use App\Models\ShiftAssignment;
use App\Models\Tenant;
use App\Services\Attendance\AttendanceEngine;
use App\Services\Attendance\AttendanceInput;
use Carbon\Carbon;

/**
 * Plain-shift compatibility proof, captured from the code as it stood BEFORE
 * two-segment shifts (docs/audit/SPLIT-SHIFT-PLAN-2026-11-30.md, "Tests").
 *
 * Every figure below is a literal that today's engine produced for a shift
 * with a single start and end. The two-segment change adds two nullable
 * columns to shifts and touches the engine; this file must pass unchanged
 * afterwards, which proves a shift with no second segment behaves exactly as
 * before. If a figure here moves, that is a behaviour change to a plain
 * shift, not a test to edit.
 *
 * Characterization, not specification: where today's answer is surprising it
 * is pinned all the same.
 *
 * Monday 12 October 2026 in Addis Ababa (UTC+3), a working day, no holiday.
 * Day shift 08:00-17:00, 60 minutes' fixed break (scheduled 480), grace 10,
 * early_departure_minutes 15 (stated here, though it is also the factory's
 * value). Night shift 22:00-06:00, same grace, break and early departure.
 */
afterEach(fn () => Carbon::setTestNow());

const PSC_ZONE = 'Africa/Addis_Ababa';

/** @return array{0: Tenant, 1: Employee, 2: Shift} */
function pscSetup(bool $night = false): array
{
    $tenant = createTenant(['timezone' => PSC_ZONE]);
    AttendanceSetting::create([...AttendanceSetting::defaults(), 'tenant_id' => $tenant->id]);
    $shift = Shift::factory()->create([
        'tenant_id' => $tenant->id,
        'start_time' => $night ? '22:00' : '08:00',
        'end_time' => $night ? '06:00' : '17:00',
        'crosses_midnight' => $night,
        'grace_minutes' => 10,
        'early_departure_minutes' => 15,
        'break_minutes' => 60,
        'working_days' => '1,2,3,4,5',
    ]);
    $employee = Employee::factory()->create(['tenant_id' => $tenant->id, 'employee_code' => 'PSC-1']);
    ShiftAssignment::factory()->create([
        'tenant_id' => $tenant->id,
        'shift_id' => $shift->id,
        'assignable_type' => Employee::class,
        'assignable_id' => $employee->id,
        'effective_from' => '2026-10-01',
    ]);

    return [$tenant, $employee, $shift];
}

/**
 * Feed punches through the engine and read back everything the plan pins.
 * A punch is [type, 'HH:MM' or 'YYYY-MM-DD HH:MM'].
 *
 * @param  list<array{0: string, 1: string}>  $punches
 * @return array{outcomes: list<array{string, int}>, conflicts: int, scheduled: int, records: list<array<string, mixed>>}
 */
function pscRun(bool $night, array $punches): array
{
    [$tenant, $employee, $shift] = pscSetup($night);
    $engine = app(AttendanceEngine::class);
    $outcomes = [];

    foreach ($punches as $i => [$type, $when]) {
        $stamp = strlen($when) > 5 ? $when : "2026-10-12 {$when}";
        $at = Carbon::parse($stamp, PSC_ZONE)->utc();
        Carbon::setTestNow($at);

        $result = $engine->record(new AttendanceInput(
            employeeId: $employee->id,
            tenantId: $tenant->id,
            source: AttendanceSource::BIOMETRIC,
            type: $type,
            idempotencyKey: "psc-{$i}",
            occurredAt: $at->toIso8601String(),
        ));
        $outcomes[] = [(string) $result->outcome?->code, (int) $result->outcome?->minutes];
    }

    $local = fn (?Carbon $moment): ?string => $moment?->copy()->setTimezone(PSC_ZONE)->format('Y-m-d H:i');

    $records = AttendanceRecord::withoutGlobalScopes()
        ->with('shift')
        ->where('employee_id', $employee->id)
        ->where('status', '!=', AttendanceStatus::VOIDED)
        ->orderBy('check_in')
        ->get()
        ->map(fn (AttendanceRecord $r) => [
            'in' => $local($r->check_in),
            'out' => $local($r->check_out),
            'status' => $r->status->value,
            'worked' => $r->workedMinutes(),
            'overtime' => $r->overtimeMinutes(),
            'late' => $engine->lateMinutes($r, PSC_ZONE),
            'early' => $engine->earlyMinutes($r, PSC_ZONE),
            'missed' => $engine->missedMinutes($r, PSC_ZONE),
        ])
        ->all();

    return [
        'outcomes' => $outcomes,
        'conflicts' => AttendanceConflict::withoutGlobalScopes()->count(),
        'scheduled' => $shift->scheduledMinutesOn('2026-10-12', PSC_ZONE),
        'records' => $records,
    ];
}

// ── Day shift 08:00-17:00 ───────────────────────────────────────────────────

it('pins an on-time day', function () {
    expect(pscRun(false, [['check_in', '07:55'], ['check_out', '17:05']]))->toBe([
        'outcomes' => [['checked_in', 0], ['checked_out', 0]],
        'conflicts' => 0,
        'scheduled' => 480,
        'records' => [
            ['in' => '2026-10-12 07:55', 'out' => '2026-10-12 17:05', 'status' => 'present',
                'worked' => 490, 'overtime' => 5, 'late' => 0, 'early' => 0, 'missed' => 0],
        ],
    ]);
});

it('pins a late arrival', function () {
    expect(pscRun(false, [['check_in', '08:30'], ['check_out', '17:00']]))->toBe([
        'outcomes' => [['checked_in_late', 30], ['checked_out', 0]],
        'conflicts' => 0,
        'scheduled' => 480,
        'records' => [
            ['in' => '2026-10-12 08:30', 'out' => '2026-10-12 17:00', 'status' => 'late',
                'worked' => 450, 'overtime' => 0, 'late' => 30, 'early' => 0, 'missed' => 30],
        ],
    ]);
});

it('pins an early departure', function () {
    expect(pscRun(false, [['check_in', '08:00'], ['check_out', '15:00']]))->toBe([
        'outcomes' => [['checked_in', 0], ['checked_out_early', 120]],
        'conflicts' => 0,
        'scheduled' => 480,
        'records' => [
            ['in' => '2026-10-12 08:00', 'out' => '2026-10-12 15:00', 'status' => 'early_leave',
                'worked' => 360, 'overtime' => 0, 'late' => 0, 'early' => 120, 'missed' => 120],
        ],
    ]);
});

it('pins a late arrival that also leaves early', function () {
    expect(pscRun(false, [['check_in', '08:30'], ['check_out', '15:00']]))->toBe([
        'outcomes' => [['checked_in_late', 30], ['checked_out_early', 120]],
        'conflicts' => 0,
        'scheduled' => 480,
        'records' => [
            ['in' => '2026-10-12 08:30', 'out' => '2026-10-12 15:00', 'status' => 'late',
                'worked' => 330, 'overtime' => 0, 'late' => 30, 'early' => 120, 'missed' => 150],
        ],
    ]);
});

it('pins overtime past the end of the shift', function () {
    expect(pscRun(false, [['check_in', '08:00'], ['check_out', '19:00']]))->toBe([
        'outcomes' => [['checked_in', 0], ['checked_out', 0]],
        'conflicts' => 0,
        'scheduled' => 480,
        'records' => [
            ['in' => '2026-10-12 08:00', 'out' => '2026-10-12 19:00', 'status' => 'present',
                'worked' => 600, 'overtime' => 120, 'late' => 0, 'early' => 0, 'missed' => 0],
        ],
    ]);
});

it('pins a check-in after the shift has ended', function () {
    expect(pscRun(false, [['check_in', '17:30'], ['check_out', '18:30']]))->toBe([
        'outcomes' => [['checked_in_late', 570], ['checked_out', 0]],
        'conflicts' => 0,
        'scheduled' => 480,
        'records' => [
            ['in' => '2026-10-12 17:30', 'out' => '2026-10-12 18:30', 'status' => 'late',
                'worked' => 0, 'overtime' => 60, 'late' => 570, 'early' => 0, 'missed' => 570],
        ],
    ]);
});

// ── Lunch out and in ────────────────────────────────────────────────────────

it('pins a lunch of an hour as one record', function () {
    expect(pscRun(false, [['check_in', '08:00'], ['check_out', '12:00'], ['check_in', '13:00'], ['check_out', '17:00']]))->toBe([
        'outcomes' => [['checked_in', 0], ['checked_out_early', 300], ['resumed', 0], ['checked_out', 0]],
        'conflicts' => 0,
        'scheduled' => 480,
        'records' => [
            ['in' => '2026-10-12 08:00', 'out' => '2026-10-12 17:00', 'status' => 'present',
                'worked' => 480, 'overtime' => 0, 'late' => 0, 'early' => 0, 'missed' => 0],
        ],
    ]);
});

it('pins a lunch of 179 minutes as one record', function () {
    expect(pscRun(false, [['check_in', '08:00'], ['check_out', '11:00'], ['check_in', '13:59'], ['check_out', '17:00']]))->toBe([
        'outcomes' => [['checked_in', 0], ['checked_out_early', 360], ['resumed', 0], ['checked_out', 0]],
        'conflicts' => 0,
        'scheduled' => 480,
        'records' => [
            ['in' => '2026-10-12 08:00', 'out' => '2026-10-12 17:00', 'status' => 'present',
                'worked' => 480, 'overtime' => 0, 'late' => 0, 'early' => 0, 'missed' => 0],
        ],
    ]);
});

it('pins an absence of 210 minutes as two records and a conflict', function () {
    expect(pscRun(false, [['check_in', '08:00'], ['check_out', '10:00'], ['check_in', '13:30'], ['check_out', '17:00']]))->toBe([
        'outcomes' => [['checked_in', 0], ['checked_out_early', 420], ['checked_in_again', 0], ['checked_out', 0]],
        'conflicts' => 1,
        'scheduled' => 480,
        'records' => [
            ['in' => '2026-10-12 08:00', 'out' => '2026-10-12 10:00', 'status' => 'early_leave',
                'worked' => 60, 'overtime' => 0, 'late' => 0, 'early' => 420, 'missed' => 420],
            ['in' => '2026-10-12 13:30', 'out' => '2026-10-12 17:00', 'status' => 'late',
                'worked' => 150, 'overtime' => 0, 'late' => 330, 'early' => 0, 'missed' => 330],
        ],
    ]);
});

it('pins a return at the shift end as a second record', function () {
    expect(pscRun(false, [['check_in', '08:00'], ['check_out', '15:00'], ['check_in', '17:00'], ['check_out', '18:00']]))->toBe([
        'outcomes' => [['checked_in', 0], ['checked_out_early', 120], ['checked_in_again', 0], ['checked_out', 0]],
        'conflicts' => 1,
        'scheduled' => 480,
        'records' => [
            ['in' => '2026-10-12 08:00', 'out' => '2026-10-12 15:00', 'status' => 'early_leave',
                'worked' => 360, 'overtime' => 0, 'late' => 0, 'early' => 120, 'missed' => 120],
            ['in' => '2026-10-12 17:00', 'out' => '2026-10-12 18:00', 'status' => 'late',
                'worked' => 0, 'overtime' => 60, 'late' => 540, 'early' => 0, 'missed' => 540],
        ],
    ]);
});

it('pins a return after the shift end as a second record', function () {
    expect(pscRun(false, [['check_in', '08:00'], ['check_out', '15:00'], ['check_in', '17:10'], ['check_out', '18:00']]))->toBe([
        'outcomes' => [['checked_in', 0], ['checked_out_early', 120], ['checked_in_again', 0], ['checked_out', 0]],
        'conflicts' => 1,
        'scheduled' => 480,
        'records' => [
            ['in' => '2026-10-12 08:00', 'out' => '2026-10-12 15:00', 'status' => 'early_leave',
                'worked' => 360, 'overtime' => 0, 'late' => 0, 'early' => 120, 'missed' => 120],
            ['in' => '2026-10-12 17:10', 'out' => '2026-10-12 18:00', 'status' => 'late',
                'worked' => 0, 'overtime' => 50, 'late' => 550, 'early' => 0, 'missed' => 550],
        ],
    ]);
});

// ── An undirected terminal: four `auto` punches ─────────────────────────────

it('pins a day of four undirected punches as one record', function () {
    expect(pscRun(false, [['auto', '08:00'], ['auto', '12:00'], ['auto', '13:00'], ['auto', '17:00']]))->toBe([
        'outcomes' => [['checked_in', 0], ['checked_out_early', 300], ['resumed', 0], ['checked_out', 0]],
        'conflicts' => 0,
        'scheduled' => 480,
        'records' => [
            ['in' => '2026-10-12 08:00', 'out' => '2026-10-12 17:00', 'status' => 'present',
                'worked' => 480, 'overtime' => 0, 'late' => 0, 'early' => 0, 'missed' => 0],
        ],
    ]);
});

// ── Night shift 22:00-06:00 ─────────────────────────────────────────────────

it('pins an on-time night shift', function () {
    expect(pscRun(true, [['check_in', '21:55'], ['check_out', '2026-10-13 06:00']]))->toBe([
        'outcomes' => [['checked_in', 0], ['checked_out', 0]],
        'conflicts' => 0,
        'scheduled' => 420,
        'records' => [
            ['in' => '2026-10-12 21:55', 'out' => '2026-10-13 06:00', 'status' => 'present',
                'worked' => 425, 'overtime' => 0, 'late' => 0, 'early' => 0, 'missed' => 0],
        ],
    ]);
});

it('pins a late night shift', function () {
    expect(pscRun(true, [['check_in', '22:30'], ['check_out', '2026-10-13 06:00']]))->toBe([
        'outcomes' => [['checked_in_late', 30], ['checked_out', 0]],
        'conflicts' => 0,
        'scheduled' => 420,
        'records' => [
            ['in' => '2026-10-12 22:30', 'out' => '2026-10-13 06:00', 'status' => 'late',
                'worked' => 390, 'overtime' => 0, 'late' => 30, 'early' => 0, 'missed' => 30],
        ],
    ]);
});
