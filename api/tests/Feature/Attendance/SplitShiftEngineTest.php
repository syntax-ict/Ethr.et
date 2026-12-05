<?php

declare(strict_types=1);

use App\Enums\AttendanceSource;
use App\Enums\AttendanceStatus;
use App\Enums\EmployeeStatus;
use App\Enums\UserRole;
use App\Exceptions\NoOpenCheckIn;
use App\Models\AttendanceConflict;
use App\Models\AttendanceRecord;
use App\Models\AttendanceSetting;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Shift;
use App\Models\ShiftAssignment;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Attendance\AttendanceEngine;
use App\Services\Attendance\AttendanceInput;
use App\Services\Attendance\AttendanceIntelligence;
use App\Services\Attendance\EnteredAttendance;
use App\Services\Attendance\MyShiftService;
use App\Services\Attendance\PresenceChecks;
use App\Services\Attendance\SplitDayJoiner;
use Carbon\Carbon;
use Illuminate\Support\Arr;

/**
 * Two-segment shifts through the attendance engine
 * (docs/ATTENDANCE-RULES.md section 11, AR-SPLIT-01 to 12).
 *
 * Every expected figure is a literal worked out by hand from the register
 * before the code existed, never read back from the engine. The shift is
 * 08:00-12:00 and 14:00-18:00 (a 120 minute gap, scheduled 480), grace 10,
 * early departure 15, no fixed break, unless a case says otherwise.
 *
 * Monday 12 October 2026 in Addis Ababa (UTC+3), a working day.
 */
afterEach(fn () => Carbon::setTestNow());

const SSE_ZONE = 'Africa/Addis_Ababa';

/** @return array{0: Tenant, 1: Employee, 2: Shift} */
function sseSetup(array $shift = []): array
{
    $tenant = createTenant(['timezone' => SSE_ZONE]);
    AttendanceSetting::create([...AttendanceSetting::defaults(), 'tenant_id' => $tenant->id]);
    $shift = Shift::factory()->create([
        'tenant_id' => $tenant->id,
        'start_time' => '08:00',
        'end_time' => '18:00',
        'split_out_time' => '12:00',
        'split_in_time' => '14:00',
        'grace_minutes' => 10,
        'early_departure_minutes' => 15,
        'break_minutes' => 0,
        'working_days' => '1,2,3,4,5',
        ...$shift,
    ]);
    $employee = Employee::factory()->create(['tenant_id' => $tenant->id, 'employee_code' => 'SSE-1']);
    ShiftAssignment::factory()->create([
        'tenant_id' => $tenant->id,
        'shift_id' => $shift->id,
        'assignable_type' => Employee::class,
        'assignable_id' => $employee->id,
        'effective_from' => '2026-10-01',
    ]);

    return [$tenant, $employee, $shift];
}

/** @return list<array<string, mixed>> */
function sseRecords(Employee $employee): array
{
    $engine = app(AttendanceEngine::class);
    $local = fn (?Carbon $moment): ?string => $moment?->copy()->setTimezone(SSE_ZONE)->format('Y-m-d H:i');

    return AttendanceRecord::withoutGlobalScopes()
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
            'late' => $engine->lateMinutes($r, SSE_ZONE),
            'early' => $engine->earlyMinutes($r, SSE_ZONE),
        ])
        ->all();
}

/**
 * Feed punches through the engine. A punch is [type, 'HH:MM' or 'YYYY-MM-DD HH:MM'].
 * A refused punch is [`refused`, 0] in the outcomes.
 *
 * @param  list<array{0: string, 1: string}>  $punches
 * @param  array<string, mixed>  $shift
 * @return array{outcomes: list<array{string, int}>, conflicts: int, scheduled: int, records: list<array<string, mixed>>}
 */
function sseRun(array $punches, array $shift = [], string $date = '2026-10-12', AttendanceSource $source = AttendanceSource::BIOMETRIC): array
{
    [$tenant, $employee, $model] = sseSetup($shift);
    $engine = app(AttendanceEngine::class);
    $outcomes = [];

    foreach ($punches as $i => [$type, $when]) {
        $stamp = strlen($when) > 5 ? $when : "{$date} {$when}";
        $at = Carbon::parse($stamp, SSE_ZONE)->utc();
        Carbon::setTestNow($at);

        try {
            $result = $engine->record(new AttendanceInput(
                employeeId: $employee->id,
                tenantId: $tenant->id,
                source: $source,
                type: $type,
                idempotencyKey: "sse-{$i}",
                occurredAt: $at->toIso8601String(),
            ));
            $outcomes[] = [(string) $result->outcome?->code, (int) $result->outcome?->minutes];
        } catch (NoOpenCheckIn) {
            $outcomes[] = ['refused', 0];
        }
    }

    return [
        'outcomes' => $outcomes,
        'conflicts' => AttendanceConflict::withoutGlobalScopes()->count(),
        'scheduled' => $model->scheduledMinutesOn($date, SSE_ZONE),
        'records' => sseRecords($employee),
    ];
}

/** One record shaped as the cases below state it. */
function sseRecord(string $in, ?string $out, string $status, int $worked, int $late, int $early, int $overtime = 0): array
{
    return ['in' => $in, 'out' => $out, 'status' => $status, 'worked' => $worked, 'overtime' => $overtime, 'late' => $late, 'early' => $early];
}

// ── The day worked as scheduled ─────────────────────────────────────────────

it('rates an on-time split day as one record of 480', function () {
    expect(sseRun([['check_in', '08:00'], ['check_out', '12:00'], ['check_in', '14:00'], ['check_out', '18:00']]))->toBe([
        'outcomes' => [['checked_in', 0], ['checked_out', 0], ['resumed', 0], ['checked_out', 0]],
        'conflicts' => 0,
        'scheduled' => 480,
        'records' => [sseRecord('2026-10-12 08:00', '2026-10-12 18:00', 'present', 480, 0, 0)],
    ]);
});

it('takes the union of the gap and an absence around it: out 11:30, back 13:45 is 450', function () {
    // Span 600, less 11:30 to 14:00 (150). The early check-out at 11:30 is
    // 30 minutes before the first segment's end, so the outcome is early with
    // 30 + 240 = 270 left; the return reclassifies it to present.
    expect(sseRun([['check_in', '08:00'], ['check_out', '11:30'], ['check_in', '13:45'], ['check_out', '18:00']]))->toBe([
        'outcomes' => [['checked_in', 0], ['checked_out_early', 270], ['resumed', 0], ['checked_out', 0]],
        'conflicts' => 0,
        'scheduled' => 480,
        'records' => [sseRecord('2026-10-12 08:00', '2026-10-12 18:00', 'present', 450, 0, 0)],
    ]);
});

it('rates a return at 14:30 as 30 late and keeps it late', function () {
    // Union 12:00 to 14:30 (150): 450 worked. Late return 30, from 14:00.
    expect(sseRun([['check_in', '08:00'], ['check_out', '12:00'], ['check_in', '14:30'], ['check_out', '18:00']]))->toBe([
        'outcomes' => [['checked_in', 0], ['checked_out', 0], ['resumed', 0], ['checked_out', 0]],
        'conflicts' => 0,
        'scheduled' => 480,
        'records' => [sseRecord('2026-10-12 08:00', '2026-10-12 18:00', 'late', 450, 30, 0)],
    ]);
});

it('keeps a return within grace present, with no late minutes', function () {
    // Back at 14:08, grace 10: present. Union 12:00 to 14:08 (128): 472 worked.
    expect(sseRun([['check_in', '08:00'], ['check_out', '12:00'], ['check_in', '14:08'], ['check_out', '18:00']])['records'])->toBe([
        sseRecord('2026-10-12 08:00', '2026-10-12 18:00', 'present', 472, 0, 0),
    ]);
});

it('counts an arrival within grace as nothing when the return is late: 08:05 and 14:30 is 30', function () {
    expect(sseRun([['check_in', '08:05'], ['check_out', '12:00'], ['check_in', '14:30'], ['check_out', '18:00']])['records'])->toBe([
        sseRecord('2026-10-12 08:05', '2026-10-12 18:00', 'late', 445, 30, 0),
    ]);
});

it('adds a late arrival and a late return: 08:30 and 14:20 is 50', function () {
    // Span 570, union 12:00 to 14:20 (140): 430.
    expect(sseRun([['check_in', '08:30'], ['check_out', '12:00'], ['check_in', '14:20'], ['check_out', '18:00']]))->toBe([
        'outcomes' => [['checked_in_late', 30], ['checked_out', 0], ['resumed', 0], ['checked_out', 0]],
        'conflicts' => 0,
        'scheduled' => 480,
        'records' => [sseRecord('2026-10-12 08:30', '2026-10-12 18:00', 'late', 430, 50, 0)],
    ]);
});

it('deducts the gap from a day punched in and out only', function () {
    expect(sseRun([['check_in', '08:00'], ['check_out', '18:00']]))->toBe([
        'outcomes' => [['checked_in', 0], ['checked_out', 0]],
        'conflicts' => 0,
        'scheduled' => 480,
        'records' => [sseRecord('2026-10-12 08:00', '2026-10-12 18:00', 'present', 480, 0, 0)],
    ]);
});

it('rejoins a gap of four hours as one record', function () {
    // 08:00-12:00 and 16:00-20:00: window 720, gap 240, scheduled 480. The
    // absence is 240, over 180, but all of it is inside the gap: limit 420.
    expect(sseRun(
        [['check_in', '08:00'], ['check_out', '12:00'], ['check_in', '16:00'], ['check_out', '20:00']],
        ['end_time' => '20:00', 'split_in_time' => '16:00'],
    ))->toBe([
        'outcomes' => [['checked_in', 0], ['checked_out', 0], ['resumed', 0], ['checked_out', 0]],
        'conflicts' => 0,
        'scheduled' => 480,
        'records' => [sseRecord('2026-10-12 08:00', '2026-10-12 20:00', 'present', 480, 0, 0)],
    ]);
});

it('covers a tea break with the fixed break and the gap with the gap', function () {
    // Tea 10:00 to 10:15, then the gap, break_minutes 15. Span 600, less the
    // fixed 15, less the gap 120 (the tea break does not touch it): 465.
    expect(sseRun(
        [['check_in', '08:00'], ['check_out', '10:00'], ['check_in', '10:15'], ['check_out', '12:00'], ['check_in', '14:00'], ['check_out', '18:00']],
        ['break_minutes' => 15],
    ))->toBe([
        'outcomes' => [['checked_in', 0], ['checked_out_early', 360], ['resumed', 0], ['checked_out', 0], ['resumed', 0], ['checked_out', 0]],
        'conflicts' => 0,
        'scheduled' => 465,
        'records' => [sseRecord('2026-10-12 08:00', '2026-10-12 18:00', 'present', 465, 0, 0)],
    ]);
});

// ── Leaving and not returning ───────────────────────────────────────────────

it('answers a check-out at 12:00 with no return as plain checked out, early 240', function () {
    expect(sseRun([['check_in', '08:00'], ['check_out', '12:00']]))->toBe([
        'outcomes' => [['checked_in', 0], ['checked_out', 0]],
        'conflicts' => 0,
        'scheduled' => 480,
        'records' => [sseRecord('2026-10-12 08:00', '2026-10-12 12:00', 'early_leave', 240, 0, 240)],
    ]);
});

it('counts 240 left after a check-out at 13:00 inside the gap', function () {
    // Span 300, gap cut to 12:00-13:00 (60): 240 worked.
    expect(sseRun([['check_in', '08:00'], ['check_out', '13:00']]))->toBe([
        'outcomes' => [['checked_in', 0], ['checked_out', 0]],
        'conflicts' => 0,
        'scheduled' => 480,
        'records' => [sseRecord('2026-10-12 08:00', '2026-10-12 13:00', 'early_leave', 240, 0, 240)],
    ]);
});

it('counts 300 left after a check-out at 11:00 and says early', function () {
    expect(sseRun([['check_in', '08:00'], ['check_out', '11:00']]))->toBe([
        'outcomes' => [['checked_in', 0], ['checked_out_early', 300]],
        'conflicts' => 0,
        'scheduled' => 480,
        'records' => [sseRecord('2026-10-12 08:00', '2026-10-12 11:00', 'early_leave', 180, 0, 300)],
    ]);
});

it('does not rejoin out 08:30, back 13:30: 300 away, 90 in the gap, limit 270', function () {
    // The first record: 30 worked, 210 + 240 = 450 left. The second begins
    // 13:30, rated against 14:00 so on time; the gap is cut to its 30
    // minutes (13:30 to 14:00): 270 - 30 = 240.
    expect(sseRun([['check_in', '08:00'], ['check_out', '08:30'], ['check_in', '13:30'], ['check_out', '18:00']]))->toBe([
        'outcomes' => [['checked_in', 0], ['checked_out_early', 450], ['checked_in_again', 0], ['checked_out', 0]],
        'conflicts' => 1,
        'scheduled' => 480,
        'records' => [
            sseRecord('2026-10-12 08:00', '2026-10-12 08:30', 'early_leave', 30, 0, 450),
            sseRecord('2026-10-12 13:30', '2026-10-12 18:00', 'present', 240, 0, 0),
        ],
    ]);
});

// ── A person who works only the afternoon ───────────────────────────────────

it('rates an afternoon-only check-in against 14:00: late 20, worked 220', function () {
    expect(sseRun([['check_in', '14:20'], ['check_out', '18:00']]))->toBe([
        'outcomes' => [['checked_in_late', 20], ['checked_out', 0]],
        'conflicts' => 0,
        'scheduled' => 480,
        'records' => [sseRecord('2026-10-12 14:20', '2026-10-12 18:00', 'late', 220, 20, 0)],
    ]);
});

// ── The day as two records ──────────────────────────────────────────────────

/** @return array{0: Tenant, 1: Employee, 2: Shift} */
function sseTwoManualRecords(): array
{
    [$tenant, $employee, $shift] = sseSetup();
    $entry = app(EnteredAttendance::class);
    $at = fn (string $time) => Carbon::parse("2026-10-12 {$time}", SSE_ZONE)->utc();

    Carbon::setTestNow($at('18:30'));
    $entry->enter($employee, '2026-10-12', $at('08:00'), $at('12:00'), [], 'sse-m1');
    $entry->enter($employee, '2026-10-12', $at('14:00'), $at('18:00'), [], 'sse-m2');

    return [$tenant, $employee, $shift];
}

it('pays the day as two unjoined records 240 + 240 with no gap taken twice', function () {
    [, $employee] = sseTwoManualRecords();

    expect(sseRecords($employee))->toBe([
        sseRecord('2026-10-12 08:00', '2026-10-12 12:00', 'early_leave', 240, 0, 240),
        sseRecord('2026-10-12 14:00', '2026-10-12 18:00', 'present', 240, 0, 0),
    ])->and(AttendanceConflict::withoutGlobalScopes()->count())->toBe(1);
});

it('gives a day joined on the Conflicts page the figures of a rejoined day', function () {
    [$tenant, $employee] = sseTwoManualRecords();
    $conflict = AttendanceConflict::withoutGlobalScopes()->firstOrFail();
    $by = User::factory()->create(['tenant_id' => $tenant->id]);

    expect(app(SplitDayJoiner::class)->join($conflict, $by))->toBeNull();

    expect(sseRecords($employee))->toBe([
        sseRecord('2026-10-12 08:00', '2026-10-12 18:00', 'present', 480, 0, 0),
    ]);
});

// ── Missing midday punches ──────────────────────────────────────────────────

it('turns 08:00, 14:00, 18:00 on an undirected terminal into two records and a conflict', function () {
    // 14:00 closes the morning (span 360, gap 120 cut to the record: 240;
    // 240 left). 18:00 is 240 away, over the 180 limit (none of that absence
    // is inside the gap), so it opens a second record, rated against 14:00:
    // late 240, still open.
    expect(sseRun([['auto', '08:00'], ['auto', '14:00'], ['auto', '18:00']]))->toBe([
        'outcomes' => [['checked_in', 0], ['checked_out', 0], ['checked_in_again', 0]],
        'conflicts' => 1,
        'scheduled' => 480,
        'records' => [
            sseRecord('2026-10-12 08:00', '2026-10-12 14:00', 'early_leave', 240, 0, 240),
            sseRecord('2026-10-12 18:00', null, 'late', 0, 240, 0),
        ],
    ]);
});

it('refuses the afternoon check-out when the midday check-in is missing on a directed source', function () {
    expect(sseRun([['check_in', '08:00'], ['check_out', '12:00'], ['check_out', '18:00']]))->toBe([
        'outcomes' => [['checked_in', 0], ['checked_out', 0], ['refused', 0]],
        'conflicts' => 0,
        'scheduled' => 480,
        'records' => [sseRecord('2026-10-12 08:00', '2026-10-12 12:00', 'early_leave', 240, 0, 240)],
    ]);
});

// ── A day off ───────────────────────────────────────────────────────────────

it('rates nothing late or early on a split shift worked on a rest day', function () {
    // Saturday 17 October, working days Monday to Friday. In at 08:30 would
    // be late; back at 14:30 would be late; out at 16:00 would be early.
    // Span 450, union 12:00 to 14:30 (150): 300. No overtime window.
    expect(sseRun(
        [['check_in', '08:30'], ['check_out', '12:00'], ['check_in', '14:30'], ['check_out', '16:00']],
        date: '2026-10-17',
    ))->toBe([
        'outcomes' => [['checked_in', 0], ['checked_out', 0], ['resumed', 0], ['checked_out', 0]],
        'conflicts' => 0,
        'scheduled' => 480,
        'records' => [sseRecord('2026-10-17 08:30', '2026-10-17 16:00', 'present', 300, 0, 0)],
    ]);
});

// ── Rating again keeps the late return ──────────────────────────────────────

it('keeps a late return late when the status is rated again after a correction', function () {
    [, $employee] = (function () {
        [$tenant, $employee, $shift] = sseSetup();
        $engine = app(AttendanceEngine::class);
        foreach ([['check_in', '08:00'], ['check_out', '12:00'], ['check_in', '14:30'], ['check_out', '18:00']] as $i => [$type, $when]) {
            $at = Carbon::parse("2026-10-12 {$when}", SSE_ZONE)->utc();
            Carbon::setTestNow($at);
            $engine->record(new AttendanceInput(employeeId: $employee->id, tenantId: $tenant->id, source: AttendanceSource::BIOMETRIC, type: $type, idempotencyKey: "sse-r{$i}", occurredAt: $at->toIso8601String()));
        }

        return [$tenant, $employee, $shift];
    })();

    $record = AttendanceRecord::withoutGlobalScopes()->where('employee_id', $employee->id)->firstOrFail();
    $record->update(['check_out' => Carbon::parse('2026-10-12 17:50', SSE_ZONE)->utc()]);
    app(AttendanceEngine::class)->reclassify($record->fresh());

    expect(sseRecords($employee))->toBe([
        sseRecord('2026-10-12 08:00', '2026-10-12 17:50', 'late', 440, 30, 0),
    ]);
});

// ── A night shift in two segments ───────────────────────────────────────────

it('rates a split night shift 20:00-00:00 and 02:00-06:00 on time as one record of 480', function () {
    // Window 20:00 to 06:00 (600), gap 00:00 to 02:00 (120): scheduled 480.
    expect(sseRun(
        [['check_in', '20:00'], ['check_out', '2026-10-13 00:00'], ['check_in', '2026-10-13 02:00'], ['check_out', '2026-10-13 06:00']],
        ['start_time' => '20:00', 'end_time' => '06:00', 'split_out_time' => '00:00', 'split_in_time' => '02:00', 'working_days' => '1,2,3,4,5,6,7'],
    ))->toBe([
        'outcomes' => [['checked_in', 0], ['checked_out', 0], ['resumed', 0], ['checked_out', 0]],
        'conflicts' => 0,
        'scheduled' => 480,
        'records' => [sseRecord('2026-10-12 20:00', '2026-10-13 06:00', 'present', 480, 0, 0)],
    ]);
});

// ── The plain figure does not move ──────────────────────────────────────────

it('keeps the scheduled figure of a plain shift at the window less the break', function (string $start, string $end, int $break, int $expected) {
    [, , $shift] = sseSetup(['start_time' => $start, 'end_time' => $end, 'split_out_time' => null, 'split_in_time' => null, 'break_minutes' => $break]);

    expect($shift->scheduledMinutesOn('2026-10-12', SSE_ZONE))->toBe($expected);
})->with([
    'day with an hour break' => ['08:00', '17:00', 60, 480],
    'night' => ['22:00', '06:00', 60, 420],
    'no break' => ['09:00', '13:00', 0, 240],
]);

// ── What reads a split shift besides the engine ─────────────────────────────

it('keeps the presence checks of a split shift out of the gap', function () {
    [$tenant, $employee, $shift] = sseSetup();
    $service = app(PresenceChecks::class);
    $at = fn (string $time) => Carbon::parse("2026-10-12 {$time}", SSE_ZONE)->utc();
    $before = $after = false;

    // In at 07:55, the shift starts 08:00: from 08:30. It ends 18:00, less 30
    // and the 15 minute answer window: until 17:15. The gap, 12:00 to 14:00, is clear.
    for ($i = 0; $i < 20; $i++) {
        $record = AttendanceRecord::factory()->create([
            'tenant_id' => $tenant->id, 'employee_id' => $employee->id, 'shift_id' => $shift->id,
            'date' => '2026-10-12', 'check_in' => $at('07:55'), 'check_out' => null,
        ])->load('shift');

        foreach ($service->times($record, 3, SSE_ZONE) as $moment) {
            expect($moment->gte($at('08:30')))->toBeTrue()
                ->and($moment->lte($at('17:15')))->toBeTrue()
                ->and($moment->gt($at('12:00')) && $moment->lt($at('14:00')))->toBeFalse();
            $before = $before || $moment->lte($at('12:00'));
            $after = $after || $moment->gte($at('14:00'));
        }
    }

    expect($before)->toBeTrue()->and($after)->toBeTrue();
});

it('plans a split shift at its scheduled 480 and counts the gap out of what was covered', function () {
    $tenant = createTenant(['timezone' => SSE_ZONE]);
    actingAsUser(['role' => UserRole::TENANT_ADMIN], $tenant);
    $department = Department::factory()->create(['tenant_id' => $tenant->id]);
    $shift = Shift::factory()->create([
        'tenant_id' => $tenant->id, 'start_time' => '08:00', 'end_time' => '18:00',
        'split_out_time' => '12:00', 'split_in_time' => '14:00', 'break_minutes' => 0, 'working_days' => '1,2,3,4,5',
    ]);
    ShiftAssignment::factory()->create([
        'tenant_id' => $tenant->id, 'shift_id' => $shift->id,
        'assignable_type' => Department::class, 'assignable_id' => $department->id, 'effective_from' => '2026-01-01',
    ]);
    $person = Employee::factory()->create([
        'tenant_id' => $tenant->id, 'department_id' => $department->id,
        'status' => EmployeeStatus::CONFIRMED, 'hire_date' => '2025-01-01',
    ]);
    // Monday 2 November 2026, 08:00 to 18:00 Addis, no midday punches.
    AttendanceRecord::factory()->create([
        'tenant_id' => $tenant->id, 'employee_id' => $person->id, 'shift_id' => $shift->id, 'date' => '2026-11-02',
        'check_in' => Carbon::parse('2026-11-02 05:00:00', 'UTC'), 'check_out' => Carbon::parse('2026-11-02 15:00:00', 'UTC'),
    ]);

    $row = test()->getJson("http://{$tenant->subdomain}.ethr.test/api/v1/shifts/coverage?from=2026-11-02&to=2026-11-08")
        ->assertOk()->json('shifts.0');

    // One person, five working days of 480; covered 600 - 120.
    expect($row['planned_minutes'])->toBe(5 * 480)->and($row['covered_minutes'])->toBe(480);
});

it('reads a split late arrival against the segment it arrived in and by its late return', function () {
    [$tenant, $employee] = sseSetup();
    $engine = app(AttendanceEngine::class);
    $punch = function (string $type, string $time, string $key) use ($engine, $tenant, $employee): void {
        $at = Carbon::parse("2026-10-12 {$time}", SSE_ZONE)->utc();
        Carbon::setTestNow($at);
        $engine->record(new AttendanceInput(employeeId: $employee->id, tenantId: $tenant->id, source: AttendanceSource::BIOMETRIC, type: $type, idempotencyKey: $key, occurredAt: $at->toIso8601String()));
    };
    $other = Employee::factory()->create(['tenant_id' => $tenant->id, 'employee_code' => 'SSE-2']);
    ShiftAssignment::factory()->create([
        'tenant_id' => $tenant->id, 'shift_id' => Shift::withoutGlobalScopes()->where('tenant_id', $tenant->id)->value('id'),
        'assignable_type' => Employee::class, 'assignable_id' => $other->id, 'effective_from' => '2026-10-01',
    ]);

    // One person works only the afternoon (in 14:20), the other is back at 14:30.
    $punch('check_in', '14:20', 'a-in');
    foreach ([['check_in', '08:00', 'b-1'], ['check_out', '12:00', 'b-2'], ['check_in', '14:30', 'b-3']] as [$type, $time, $key]) {
        $at = Carbon::parse("2026-10-12 {$time}", SSE_ZONE)->utc();
        Carbon::setTestNow($at);
        $engine->record(new AttendanceInput(employeeId: $other->id, tenantId: $tenant->id, source: AttendanceSource::BIOMETRIC, type: $type, idempotencyKey: $key, occurredAt: $at->toIso8601String()));
    }

    $late = app(AttendanceIntelligence::class)->getLateArrivals($tenant->id, '2026-10-12')
        ->mapWithKeys(fn (array $row) => [$row['record']->employee_id => [$row['minutes_late'], $row['shift_start']]]);

    expect($late[$employee->id])->toBe([20, '14:00:00'])
        ->and($late[$other->id])->toBe([30, '08:00:00']);
});

it('tells the punch assistant a split shift is two segments and a plain one is not', function () {
    [, , $split] = sseSetup();
    $plain = Shift::factory()->create(['tenant_id' => $split->tenant_id, 'start_time' => '08:00', 'end_time' => '17:00']);
    $service = app(MyShiftService::class);
    $day = Carbon::parse('2026-10-12', SSE_ZONE);

    expect(Arr::only($service->shiftWindow($split, $day), ['start_time', 'end_time', 'split_out_time', 'split_in_time']))
        ->toBe(['start_time' => '08:00', 'end_time' => '18:00', 'split_out_time' => '12:00', 'split_in_time' => '14:00'])
        ->and(Arr::only($service->shiftWindow($plain, $day), ['split_out_time', 'split_in_time']))
        ->toBe(['split_out_time' => null, 'split_in_time' => null]);
});

// ── An absence after the gap opened is not a return from it ─────────────────

it('does not read a break taken in the afternoon as a late return from the gap', function () {
    // In at 08:00 and on site through the gap without punching, out 15:00 and
    // back 15:30. The absence starts after the second segment's start (14:00),
    // so it is no return from the gap (AR-SPLIT-04): present, late 0. Worked:
    // span 600 less the scheduled gap 120 (AR-SPLIT-02) is 480. The 30 minute
    // absence lies outside the gap and break_minutes is 0 on this shift, so
    // only the gap comes off (the engine does not deduct recorded absences
    // beyond the gap; break_minutes is the shift's own allowance for them).
    $result = sseRun([['check_in', '08:00'], ['check_out', '15:00'], ['check_in', '15:30'], ['check_out', '18:00']]);

    expect($result['records'])->toBe([
        sseRecord('2026-10-12 08:00', '2026-10-12 18:00', 'present', 480, 0, 0),
    ]);
});

it('still rates a genuine late return at 14:30 as 30 late after a gap absence', function () {
    expect(sseRun([['check_in', '08:00'], ['check_out', '12:00'], ['check_in', '14:30'], ['check_out', '18:00']])['records'])->toBe([
        sseRecord('2026-10-12 08:00', '2026-10-12 18:00', 'late', 450, 30, 0),
    ]);
});

/**
 * A record on the split shift written straight to the table, so its metadata and its seconds are exactly as given.
 *
 * @param  mixed  $metadata  what the metadata column holds, any JSON value
 */
function sseStoredRecord(string $checkIn, string $checkOut, mixed $metadata): AttendanceRecord
{
    [$tenant, $employee, $shift] = sseSetup();
    $record = AttendanceRecord::factory()->create([
        'tenant_id' => $tenant->id,
        'employee_id' => $employee->id,
        'shift_id' => $shift->id,
        'date' => '2026-10-12',
        'check_in' => Carbon::parse('2026-10-12 08:00', SSE_ZONE)->utc(),
        'check_out' => Carbon::parse('2026-10-12 18:00', SSE_ZONE)->utc(),
        'status' => AttendanceStatus::PRESENT,
    ]);
    DB::table('attendance_records')->where('id', $record->id)->update([
        'check_in' => Carbon::parse($checkIn, SSE_ZONE)->utc()->format('Y-m-d H:i:s'),
        'check_out' => Carbon::parse($checkOut, SSE_ZONE)->utc()->format('Y-m-d H:i:s'),
        'metadata' => json_encode($metadata),
    ]);

    return AttendanceRecord::withoutGlobalScopes()->with('shift')->findOrFail($record->id);
}

describe('mutation survivors, overtime group: what a record\'s breaks may hold (AR-SPLIT-02, AR-SPLIT-15)', function () {
    it('reads an in with no out before it as no absence', function () {
        $at = Carbon::parse('2026-10-12 14:30', SSE_ZONE)->utc()->toIso8601String();

        $record = sseStoredRecord('2026-10-12 08:00', '2026-10-12 18:00', ['breaks' => [['type' => 'in', 'at' => $at]]]);

        expect($record->workedMinutes())->toBe(480);
    });

    it('cuts a record stored with seconds down, not up, when the gap meets its end (AR-CLOCK-04, AR-CLOCK-06)', function () {
        $record = sseStoredRecord('2026-10-12 08:00:00', '2026-10-12 13:00:59', []);

        expect($record->workedMinutes())->toBe(240);
    });

    it('reads breaks that are not a list as no absence', function () {
        $record = sseStoredRecord('2026-10-12 08:00', '2026-10-12 18:00', ['breaks' => 'x']);

        expect($record->workedMinutes())->toBe(480)
            ->and(AttendanceRecord::absencesIn(['breaks' => 'x'], 0, PHP_INT_MAX))->toBe([]);
    });

    it('reads an entry without a time as no absence', function () {
        $metadata = ['breaks' => [['type' => 'out'], ['type' => 'in', 'at' => '2026-10-12T08:00:00+00:00']]];

        expect(AttendanceRecord::absencesIn($metadata, 0, PHP_INT_MAX))->toBe([])
            ->and(AttendanceRecord::absencesIn(['breaks' => [['at' => '2026-10-12T08:00:00+00:00'], ['type' => 'in', 'at' => '2026-10-12T09:00:00+00:00']]], 0, PHP_INT_MAX))->toBe([]);
    });

    it('reads metadata that is a JSON scalar as no absence', function () {
        $record = sseStoredRecord('2026-10-12 08:00', '2026-10-12 18:00', 'x');

        expect($record->workedMinutes())->toBe(480);
    });
});

// An absence that begins exactly when the gap ends does not overlap it (AR-SPLIT-02), so it is an ordinary break: 600 - 120 = 480.
// AR-SPLIT-04's parenthetical (an absence that begins at or after split_in_time is an ordinary break, not a return from the gap) gives late 0.
it('keeps an absence that begins when the gap ends out of the union, and reads no late return (AR-SPLIT-02, AR-SPLIT-04)', function () {
    $run = sseRun([['check_in', '08:00'], ['check_out', '14:00'], ['check_in', '14:30'], ['check_out', '18:00']]);

    expect($run['records'])->toHaveCount(1)
        ->and($run['records'][0]['worked'])->toBe(480)
        ->and($run['records'][0]['late'])->toBe(0);
});

// Characterisation of an ambiguity in the register (waiting-list item 23): AR-SPLIT-02 says an absence joins the gap's union when it
// "overlaps" the gap, AR-MIN-04 and its tea-break sentence say "touches". Today an absence that ends exactly when the gap begins shares no
// time with it and is not in the union: 480. Read as "touches" it would be 450. If the owner rules the other way this test changes.
it('keeps an absence that ends when the gap begins out of the union (characterisation, AR-SPLIT-02 against AR-MIN-04)', function () {
    $run = sseRun([['check_in', '08:00'], ['check_out', '11:30'], ['check_in', '12:00'], ['check_out', '18:00']]);

    expect($run['records'])->toHaveCount(1)
        ->and($run['records'][0]['worked'])->toBe(480)
        ->and($run['records'][0]['late'])->toBe(0);
});
it('never reads a split shift record below zero minutes (AR-MIN-04)', function () {
    $run = sseRun([['check_in', '08:00'], ['check_out', '08:10']], ['break_minutes' => 30]);

    expect($run['records'][0]['worked'])->toBe(0);
});
