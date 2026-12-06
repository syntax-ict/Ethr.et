<?php

declare(strict_types=1);

use App\Enums\AttendanceSource;
use App\Enums\AttendanceStatus;
use App\Enums\CorrectionKind;
use App\Enums\CorrectionStatus;
use App\Enums\UserRole;
use App\Models\AttendanceConflict;
use App\Models\AttendanceCorrection;
use App\Models\AttendanceRecord;
use App\Models\AttendanceSetting;
use App\Models\Employee;
use App\Models\Shift;
use App\Models\ShiftAssignment;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Attendance\AttendanceEngine;
use App\Services\Attendance\AttendanceInput;
use App\Services\Attendance\SplitDayJoiner;
use App\Services\CurrentTenant;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * AR-SPLIT-16: a record's times at work (`spans`) and, on a split shift, the
 * recorded spans assigned to the shift's two segments (`segments`). Display
 * only. The plan is docs/upgradeing-plan/split-shift-times-display-plan-2026-12-06.md,
 * and every expected value below is the plan's own table (section 2c) typed
 * by hand, never read back from the code under test.
 *
 * Reference shift "Morning": 08:30 to 12:30 and 13:30 to 17:30, grace 10,
 * early departure 15, no fixed break. Monday 7 December 2026 in Addis Ababa
 * (UTC+3). Every helper here starts rst so it cannot collide with another
 * test file's global function.
 */
const RST_ZONE = 'Africa/Addis_Ababa';
const RST_DAY = '2026-12-07';

afterEach(fn () => Carbon::setTestNow());

/** @return array{0: Tenant, 1: Employee, 2: Shift|null} */
function rstSetup(array $shift = [], bool $withShift = true): array
{
    $tenant = createTenant(['timezone' => RST_ZONE]);
    AttendanceSetting::create([...AttendanceSetting::defaults(), 'tenant_id' => $tenant->id]);
    $employee = Employee::factory()->create(['tenant_id' => $tenant->id, 'hire_date' => '2025-01-01']);

    if (! $withShift) {
        return [$tenant, $employee, null];
    }

    $model = Shift::factory()->create([
        'tenant_id' => $tenant->id,
        'start_time' => '08:30',
        'end_time' => '17:30',
        'split_out_time' => '12:30',
        'split_in_time' => '13:30',
        'grace_minutes' => 10,
        'early_departure_minutes' => 15,
        'break_minutes' => 0,
        'working_days' => '1,2,3,4,5',
        ...$shift,
    ]);
    ShiftAssignment::factory()->create([
        'tenant_id' => $tenant->id,
        'shift_id' => $model->id,
        'assignable_type' => Employee::class,
        'assignable_id' => $employee->id,
        'effective_from' => '2026-10-01',
    ]);

    return [$tenant, $employee, $model];
}

function rstAt(string $time, string $day = RST_DAY): Carbon
{
    return Carbon::parse("{$day} {$time}", RST_ZONE)->utc();
}

function rstPunch(Tenant $tenant, Employee $employee, string $type, string $time): void
{
    $at = rstAt($time);
    Carbon::setTestNow($at);

    app(AttendanceEngine::class)->record(new AttendanceInput(
        employeeId: $employee->id,
        tenantId: $tenant->id,
        source: AttendanceSource::BIOMETRIC,
        type: $type,
        idempotencyKey: 'rst-'.$type.'-'.$time.'-'.uniqid(),
        occurredAt: $at->toIso8601String(),
    ));
}

/**
 * Feed punches through the engine, as sseRun does. A punch is [type, 'HH:MM'].
 *
 * @param  list<array{0: string, 1: string}>  $punches
 * @param  array<string, mixed>  $shift
 * @return array{0: Tenant, 1: Employee}
 */
function rstLive(array $punches, array $shift = [], bool $withShift = true): array
{
    [$tenant, $employee] = rstSetup($shift, $withShift);
    foreach ($punches as [$type, $time]) {
        rstPunch($tenant, $employee, $type, $time);
    }

    return [$tenant, $employee];
}

/**
 * The person's records as a list/read does: shift loaded, in check-in order,
 * the voided ones too.
 *
 * @return list<AttendanceRecord>
 */
function rstRecords(Employee $employee): array
{
    return AttendanceRecord::withoutGlobalScopes()
        ->with('shift')
        ->where('employee_id', $employee->id)
        ->orderByRaw('check_in IS NULL, check_in')
        ->orderBy('id')
        ->get()
        ->all();
}

/**
 * What a record shows, in Addis wall clock: its spans as [in, out] pairs and
 * its segments as [first_in, first_out, second_in, second_out], or null.
 *
 * @return array{spans: list<array{0: string|null, 1: string|null}>, segments: list<string|null>|null}
 */
function rstView(AttendanceRecord $record): array
{
    $clock = fn (?string $iso): ?string => $iso === null ? null : Carbon::parse($iso)->setTimezone(RST_ZONE)->format('H:i');
    $segments = $record->segmentTimes();

    return [
        'spans' => array_map(fn (array $s): array => [$clock($s['in']), $clock($s['out'])], $record->presenceSpans()),
        'segments' => $segments === null ? null : [$clock($segments['first_in']), $clock($segments['first_out']), $clock($segments['second_in']), $clock($segments['second_out'])],
    ];
}

/** The day's records as the plan states them: a list of [spans, segments]. */
function rstExpect(array ...$records): array
{
    return array_map(fn (array $r): array => ['spans' => $r[0], 'segments' => $r[1]], $records);
}

function rstUrl(Tenant $tenant, string $path): string
{
    return "http://{$tenant->subdomain}.ethr.test/api/v1/{$path}";
}

/** A correction on the record, approved through the API as HR does. */
function rstCorrect(Tenant $tenant, AttendanceRecord $record, ?Carbon $in, ?Carbon $out): void
{
    $correction = AttendanceCorrection::factory()->create([
        'tenant_id' => $tenant->id,
        'attendance_record_id' => $record->id,
        'employee_id' => $record->employee_id,
        'kind' => CorrectionKind::CORRECTION,
        'status' => CorrectionStatus::PENDING,
        'date' => RST_DAY,
        'proposed_check_in' => $in,
        'proposed_check_out' => $out,
    ]);
    actingAsUser(['role' => UserRole::HR_ADMIN], $tenant);
    test()->putJson(rstUrl($tenant, "attendance/corrections/{$correction->public_id}/approve"))->assertOk();
}

/** A closed day built live, then one approved correction moving the check-in, the check-out or both. */
function rstClosedDay(array $punches, ?string $in = null, ?string $out = null): array
{
    [$tenant, $employee] = rstLive($punches);
    $record = rstRecords($employee)[0];
    rstCorrect($tenant, $record, $in === null ? null : rstAt($in), $out === null ? null : rstAt($out));

    return rstRecords($employee);
}

/**
 * The plan's section 2c, one case each, built the way the plan says. Each
 * case is a closure returning the day's records; the hand-written ones are:
 * E22 (an orphan check-out: the engine refuses a check-out with nothing open,
 * and no other path writes a record with no check-in).
 */
dataset('rst-examples', [
    'E1 on time, rejoined into one record' => [
        fn () => rstRecords(rstLive([['check_in', '08:30'], ['check_out', '12:30'], ['check_in', '13:30'], ['check_out', '17:30']])[1]),
        rstExpect([[['08:30', '12:30'], ['13:30', '17:30']], ['08:30', '12:30', '13:30', '17:30']]),
    ],
    'E2 back at 13:50' => [
        fn () => rstRecords(rstLive([['check_in', '08:30'], ['check_out', '12:30'], ['check_in', '13:50'], ['check_out', '17:30']])[1]),
        rstExpect([[['08:30', '12:30'], ['13:50', '17:30']], ['08:30', '12:30', '13:50', '17:30']]),
    ],
    'E3 no midday punches' => [
        fn () => rstRecords(rstLive([['check_in', '08:30'], ['check_out', '17:30']])[1]),
        rstExpect([[['08:30', '17:30']], ['08:30', null, null, '17:30']]),
    ],
    'E4 a tea break, then the gap' => [
        fn () => rstRecords(rstLive([['check_in', '08:30'], ['check_out', '10:00'], ['check_in', '10:15'], ['check_out', '12:30'], ['check_in', '13:30'], ['check_out', '17:30']])[1]),
        rstExpect([[['08:30', '10:00'], ['10:15', '12:30'], ['13:30', '17:30']], ['08:30', '12:30', '13:30', '17:30']]),
    ],
    // MARKED: the plan's table (2c) says "four spans" for E5, but 2a on its own
    // punches gives three: 15:00 to 15:15 is the only absence, so 13:30-17:30 splits
    // into two spans and the day has 08:30-12:30, 13:30-15:00 and 15:15-17:30.
    // The algorithm is kept and the table is reported (PR 1 report, BASELINE 25dj).
    'E5 a break after the second segment starts (plan table says four spans, 2a gives three)' => [
        fn () => rstRecords(rstLive([['check_in', '08:30'], ['check_out', '12:30'], ['check_in', '13:30'], ['check_out', '15:00'], ['check_in', '15:15'], ['check_out', '17:30']])[1]),
        rstExpect([[['08:30', '12:30'], ['13:30', '15:00'], ['15:15', '17:30']], ['08:30', '12:30', '13:30', '17:30']]),
    ],
    'E6 out 11:30, back 13:45' => [
        fn () => rstRecords(rstLive([['check_in', '08:30'], ['check_out', '11:30'], ['check_in', '13:45'], ['check_out', '17:30']])[1]),
        rstExpect([[['08:30', '11:30'], ['13:45', '17:30']], ['08:30', '11:30', '13:45', '17:30']]),
    ],
    // MARKED: as E5, the plan's table says "four spans"; 2a gives three: the
    // absences are 12:30-12:45 and 12:50-13:30, so the spans are
    // 08:30-12:30, 12:45-12:50 and 13:30-17:30. The segments agree with the table.
    'E7 a second absence after the return (plan table says four spans, 2a gives three)' => [
        fn () => rstRecords(rstLive([['check_in', '08:30'], ['check_out', '12:30'], ['check_in', '12:45'], ['check_out', '12:50'], ['check_in', '13:30'], ['check_out', '17:30']])[1]),
        rstExpect([[['08:30', '12:30'], ['12:45', '12:50'], ['13:30', '17:30']], ['08:30', '12:30', '12:45', '17:30']]),
    ],
    'E8 out at 12:30 and not back' => [
        fn () => rstRecords(rstLive([['check_in', '08:30'], ['check_out', '12:30']])[1]),
        rstExpect([[['08:30', '12:30']], ['08:30', '12:30', null, null]]),
    ],
    'E9 back at 13:30, still in' => [
        fn () => rstRecords(rstLive([['check_in', '08:30'], ['check_out', '12:30'], ['check_in', '13:30']])[1]),
        rstExpect([[['08:30', '12:30'], ['13:30', null]], ['08:30', '12:30', '13:30', null]]),
    ],
    'E10 a terminal break button, no return yet' => [
        fn () => rstRecords(rstLive([['check_in', '08:30'], ['break_out', '12:30']])[1]),
        rstExpect([[['08:30', '12:30']], ['08:30', '12:30', null, null]]),
    ],
    'E11 afternoon only' => [
        fn () => rstRecords(rstLive([['check_in', '13:35'], ['check_out', '17:30']])[1]),
        rstExpect([[['13:35', '17:30']], [null, null, '13:35', '17:30']]),
    ],
    'E12 arrives in the gap' => [
        fn () => rstRecords(rstLive([['check_in', '13:00'], ['check_out', '17:30']])[1]),
        rstExpect([[['13:00', '17:30']], [null, null, '13:00', '17:30']]),
    ],
    'E13 the day as two records' => [
        fn () => rstRecords(rstLive([['check_in', '08:30'], ['check_out', '08:45'], ['check_in', '13:30'], ['check_out', '17:30']])[1]),
        rstExpect(
            [[['08:30', '08:45']], ['08:30', '08:45', null, null]],
            [[['13:30', '17:30']], [null, null, '13:30', '17:30']],
        ),
    ],
    'E14 E13 after Join split days' => [
        function () {
            [$tenant, $employee] = rstLive([['check_in', '08:30'], ['check_out', '08:45'], ['check_in', '13:30'], ['check_out', '17:30']]);
            $by = User::factory()->create(['tenant_id' => $tenant->id]);
            expect(app(SplitDayJoiner::class)->join(AttendanceConflict::withoutGlobalScopes()->sole(), $by))->toBeNull();

            return rstRecords($employee);
        },
        rstExpect(
            [[['08:30', '08:45'], ['13:30', '17:30']], ['08:30', '08:45', '13:30', '17:30']],
            [[['13:30', '17:30']], null],
        ),
    ],
    'E15 no shift' => [
        fn () => rstRecords(rstLive([['check_in', '08:30'], ['check_out', '17:30']], withShift: false)[1]),
        rstExpect([[['08:30', '17:30']], null]),
    ],
    'E16 a plain shift with a lunch rejoin' => [
        fn () => rstRecords(rstLive(
            [['check_in', '08:50'], ['check_out', '12:05'], ['check_in', '13:55'], ['check_out', '17:00']],
            ['split_out_time' => null, 'split_in_time' => null, 'break_minutes' => 60],
        )[1]),
        rstExpect([[['08:50', '12:05'], ['13:55', '17:00']], null]),
    ],
    'E17 E9 closed by auto check-out' => [
        function () {
            [$tenant, $employee] = rstLive([['check_in', '08:30'], ['check_out', '12:30'], ['check_in', '13:30']]);
            AttendanceSetting::withoutGlobalScopes()->where('tenant_id', $tenant->id)->update(['auto_checkout_enabled' => true]);
            Carbon::setTestNow(rstAt('21:00'));
            test()->artisan('attendance:auto-checkout')->assertSuccessful();
            app(CurrentTenant::class)->set($tenant);

            return rstRecords($employee);
        },
        rstExpect([[['08:30', '12:30'], ['13:30', '17:30']], ['08:30', '12:30', '13:30', '17:30']]),
    ],
    'E18 a correction moves the check-out to 12:00' => [
        fn () => rstClosedDay([['check_in', '08:30'], ['check_out', '12:30'], ['check_in', '13:30'], ['check_out', '17:30']], out: '12:00'),
        rstExpect([[['08:30', '12:00']], ['08:30', '12:00', null, null]]),
    ],
    'E19 a correction moves only the check-in of E3' => [
        fn () => rstClosedDay([['check_in', '08:30'], ['check_out', '17:30']], in: '08:40'),
        rstExpect([[['08:40', '17:30']], ['08:40', null, null, '17:30']]),
    ],
    'E20 out at 11:00, never back' => [
        fn () => rstRecords(rstLive([['check_in', '08:30'], ['check_out', '11:00']])[1]),
        rstExpect([[['08:30', '11:00']], ['08:30', '11:00', null, null]]),
    ],
    'E21 no midday punches, out at 15:00' => [
        fn () => rstRecords(rstLive([['check_in', '08:30'], ['check_out', '15:00']])[1]),
        rstExpect([[['08:30', '15:00']], ['08:30', null, null, '15:00']]),
    ],
    'E22 an orphan check-out (written by hand)' => [
        function () {
            [$tenant, $employee, $shift] = rstSetup();
            AttendanceRecord::factory()->create([
                'tenant_id' => $tenant->id,
                'employee_id' => $employee->id,
                'shift_id' => $shift->id,
                'date' => RST_DAY,
                'status' => AttendanceStatus::PRESENT,
                'check_in' => null,
                'check_out' => rstAt('17:30'),
            ]);

            return rstRecords($employee);
        },
        rstExpect([[[null, '17:30']], [null, null, null, '17:30']]),
    ],
]);

it('reads the plan\'s worked example', function (Closure $build, array $expected) {
    $records = $build();

    expect(array_map('rstView', $records))->toBe($expected);
})->with('rst-examples');

describe('what the day says about itself', function () {
    it('keeps E2 late by the 20 minutes its second segment starts after', function () {
        [, $employee] = rstLive([['check_in', '08:30'], ['check_out', '12:30'], ['check_in', '13:50'], ['check_out', '17:30']]);
        $record = rstRecords($employee)[0];

        expect($record->status)->toBe(AttendanceStatus::LATE)
            ->and(app(AttendanceEngine::class)->lateMinutes($record, RST_ZONE))->toBe(20);
    });

    it('does not load the shift for itself: a record read without it has no segments', function () {
        [, $employee] = rstLive([['check_in', '08:30'], ['check_out', '12:30'], ['check_in', '13:30'], ['check_out', '17:30']]);
        $bare = AttendanceRecord::withoutGlobalScopes()->where('employee_id', $employee->id)->sole();

        DB::enableQueryLog();
        DB::flushQueryLog();
        $segments = $bare->segmentTimes();
        $spans = $bare->presenceSpans();

        expect($segments)->toBeNull()
            ->and($bare->relationLoaded('shift'))->toBeFalse()
            ->and(count($spans))->toBe(2)
            ->and(DB::getQueryLog())->toBe([]);
    });

    it('gives a voided record no segments, and no second showing of the afternoon', function () {
        [, $employee] = rstLive([['check_in', '08:30'], ['check_out', '17:30']]);
        $record = rstRecords($employee)[0];
        expect($record->segmentTimes())->not->toBeNull();

        $record->update(['status' => AttendanceStatus::VOIDED]);

        expect($record->fresh('shift')->segmentTimes())->toBeNull();
    });

    it('gives a record whose shift was deleted afterwards no segments but still its spans', function () {
        [, $employee] = rstLive([['check_in', '08:30'], ['check_out', '12:30'], ['check_in', '13:30'], ['check_out', '17:30']]);
        Shift::withoutGlobalScopes()->where('tenant_id', $employee->tenant_id)->delete();
        $record = AttendanceRecord::withoutGlobalScopes()->with('shift')->where('employee_id', $employee->id)->sole();

        expect($record->segmentTimes())->toBeNull()
            ->and(count($record->presenceSpans()))->toBe(2);
    });

    it('returns no spans and no segments for a record with no punch', function () {
        [$tenant, $employee, $shift] = rstSetup();
        $empty = AttendanceRecord::factory()->create([
            'tenant_id' => $tenant->id, 'employee_id' => $employee->id, 'shift_id' => $shift->id,
            'date' => RST_DAY, 'check_in' => null, 'check_out' => null,
        ])->load('shift');

        expect($empty->presenceSpans())->toBe([])->and($empty->segmentTimes())->toBeNull();
    });

    it('formats the instants as the check-in is formatted', function () {
        [, $employee] = rstLive([['check_in', '08:30'], ['check_out', '12:30'], ['check_in', '13:50'], ['check_out', '17:30']]);
        $record = rstRecords($employee)[0];

        expect($record->presenceSpans()[0]['in'])->toBe($record->check_in->toIso8601String())
            ->and($record->presenceSpans()[1]['out'])->toBe($record->check_out->toIso8601String())
            ->and($record->segmentTimes()['second_in'])->toBe('2026-12-07T10:50:00+00:00');
    });
});

describe('agreement with the engine\'s own late return', function () {
    it('puts the second segment in exactly lateReturnMinutes after split_in_time', function (array $punches) {
        [, $employee] = rstLive($punches);
        $engine = app(AttendanceEngine::class);
        $checked = 0;

        foreach (rstRecords($employee) as $record) {
            $late = $engine->lateReturnMinutes($record, RST_ZONE);
            if ($late <= 0) {
                continue;
            }
            $checked++;
            $secondIn = Carbon::parse($record->segmentTimes()['second_in']);

            expect((int) rstAt('13:30')->diffInMinutes($secondIn))->toBe($late);
        }

        expect($checked)->toBe(1);
    })->with([
        'back at 13:50' => [[['check_in', '08:30'], ['check_out', '12:30'], ['check_in', '13:50'], ['check_out', '17:30']]],
        'back at 14:30' => [[['check_in', '08:30'], ['check_out', '12:30'], ['check_in', '14:30'], ['check_out', '17:30']]],
        'out 11:30, back 14:05' => [[['check_in', '08:30'], ['check_out', '11:30'], ['check_in', '14:05'], ['check_out', '17:30']]],
        'a tea break first, back at 13:45' => [[['check_in', '08:30'], ['check_out', '10:00'], ['check_in', '10:15'], ['check_out', '12:30'], ['check_in', '13:45'], ['check_out', '17:30']]],
        'still in at 13:40' => [[['check_in', '08:30'], ['check_out', '12:30'], ['check_in', '13:40']]],
        'two absences, the first return counts' => [[['check_in', '08:30'], ['check_out', '12:30'], ['check_in', '13:45'], ['check_out', '14:00'], ['check_in', '14:10'], ['check_out', '17:30']]],
    ]);
});

describe('on the attendance endpoints', function () {
    it('lists spans and segments, and still no numeric id', function () {
        [$tenant, $employee] = rstLive([['check_in', '08:30'], ['check_out', '12:30'], ['check_in', '13:50'], ['check_out', '17:30']]);
        actingAsUser(['role' => UserRole::HR_ADMIN], $tenant);

        $response = test()->getJson(rstUrl($tenant, 'attendance?filter[date_from]='.RST_DAY))->assertOk();
        $row = $response->json('data.0');

        expect($row['spans'])->toBe([
            ['in' => '2026-12-07T05:30:00+00:00', 'out' => '2026-12-07T09:30:00+00:00'],
            ['in' => '2026-12-07T10:50:00+00:00', 'out' => '2026-12-07T14:30:00+00:00'],
        ])->and($row['segments'])->toBe([
            'first_in' => '2026-12-07T05:30:00+00:00',
            'first_out' => '2026-12-07T09:30:00+00:00',
            'second_in' => '2026-12-07T10:50:00+00:00',
            'second_out' => '2026-12-07T14:30:00+00:00',
        ])->and(array_key_exists('id', $row))->toBeFalse()
            ->and($row['employee_public_id'])->toBe($employee->public_id);
    });

    it('lists a plain shift with spans and a null segments', function () {
        [$tenant] = rstLive([['check_in', '08:30'], ['check_out', '17:30']], ['split_out_time' => null, 'split_in_time' => null]);
        actingAsUser(['role' => UserRole::HR_ADMIN], $tenant);

        $row = test()->getJson(rstUrl($tenant, 'attendance'))->assertOk()->json('data.0');

        expect($row['spans'])->toHaveCount(1)->and($row['segments'])->toBeNull();
    });

    it('carries both fields on the check-in response', function () {
        [$tenant, $employee] = rstSetup();
        $worker = createUser(['role' => UserRole::EMPLOYEE, 'employee_id' => $employee->id], $tenant);
        test()->actingAs($worker);
        Carbon::setTestNow(rstAt('08:30'));

        $response = test()->postJson(rstUrl($tenant, 'attendance/check-in'), ['idempotency_key' => 'rst-web-in'])->assertSuccessful();
        $data = $response->json('data') ?? $response->json();

        expect($data)->toHaveKeys(['spans', 'segments', 'was_duplicate'])
            ->and($data['spans'])->toBe([['in' => '2026-12-07T05:30:00+00:00', 'out' => null]]);
    });

    it('renders the intelligence page with an open split record, its segments null and no lazy load', function () {
        [$tenant, $employee, $shift] = rstSetup();
        actingAsUser(['role' => UserRole::HR_ADMIN], $tenant);
        AttendanceRecord::factory()->checkInOnly()->create([
            'tenant_id' => $tenant->id,
            'employee_id' => $employee->id,
            'shift_id' => $shift->id,
            'date' => RST_DAY,
            'check_in' => rstAt('08:30'),
            'metadata' => ['breaks' => [['type' => 'out', 'at' => rstAt('12:30')->toIso8601String()]]],
        ]);

        $response = test()->getJson(rstUrl($tenant, 'attendance/intelligence?date='.RST_DAY))
            ->assertOk()
            ->assertJsonPath('missing_punches.count', 1);

        $record = $response->json('missing_punches.records.0');
        expect($record)->toHaveKey('segments')
            ->and($record['segments'])->toBeNull()
            ->and($record['spans'])->toHaveCount(1);
    });

    it('costs the same queries for a page of 25 split records with breaks as for a page of 1', function () {
        $count = function (int $records): int {
            [$tenant, $employee, $shift] = rstSetup();
            actingAsUser(['role' => UserRole::HR_ADMIN], $tenant);
            for ($i = 0; $i < $records; $i++) {
                $day = Carbon::parse(RST_DAY)->addDays($i)->format('Y-m-d');
                AttendanceRecord::factory()->create([
                    'tenant_id' => $tenant->id,
                    'employee_id' => $employee->id,
                    'shift_id' => $shift->id,
                    'date' => $day,
                    'check_in' => rstAt('08:30', $day),
                    'check_out' => rstAt('17:30', $day),
                    'metadata' => ['breaks' => [
                        ['type' => 'out', 'at' => rstAt('12:30', $day)->toIso8601String()],
                        ['type' => 'in', 'at' => rstAt('13:50', $day)->toIso8601String()],
                        ['type' => 'out', 'at' => rstAt('15:00', $day)->toIso8601String()],
                        ['type' => 'in', 'at' => rstAt('15:15', $day)->toIso8601String()],
                    ]],
                ]);
            }

            // The first request warms the per-process zone cache; count the second.
            test()->getJson(rstUrl($tenant, 'attendance?per_page=50'))->assertOk();
            DB::enableQueryLog();
            DB::flushQueryLog();
            $page = test()->getJson(rstUrl($tenant, 'attendance?per_page=50'))->assertOk();
            $queries = count(DB::getQueryLog());
            DB::disableQueryLog();

            expect($page->json('data'))->toHaveCount($records)
                ->and($page->json('data.0.segments.second_in'))->not->toBeNull();

            return $queries;
        };

        $one = $count(1);
        $many = $count(25);

        expect($many)->toBe($one);
    });
});
