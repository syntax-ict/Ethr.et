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
use Carbon\Exceptions\InvalidFormatException;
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

afterEach(function () {
    Carbon::setTestNow();
    rstZone(RST_ZONE);
});

/** The zone the tenant of this test is in; Addis Ababa unless a test says otherwise. */
function rstZone(?string $set = null): string
{
    static $zone = RST_ZONE;
    if ($set !== null) {
        $zone = $set;
    }

    return $zone;
}

/**
 * AttendanceRecord caches a tenant's zone in a private static for the life of
 * the process, and a rolled-back transaction can hand the next test the same
 * tenant id. Forget it, from the test side, so each test reads its own zone.
 */
function rstForgetZones(): void
{
    $property = new ReflectionProperty(AttendanceRecord::class, 'zones');
    $property->setValue(null, []);
}

/** @return array{0: Tenant, 1: Employee, 2: Shift|null} */
function rstSetup(array $shift = [], bool $withShift = true): array
{
    rstForgetZones();
    $tenant = createTenant(['timezone' => rstZone()]);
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

/** A wall-clock time on the day, or a full 'Y-m-d H:i' stamp, in the test's zone, as UTC. */
function rstAt(string $time, string $day = RST_DAY): Carbon
{
    return Carbon::parse(strlen($time) > 5 ? $time : "{$day} {$time}", rstZone())->utc();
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
    $clock = fn (?string $iso): ?string => $iso === null ? null : Carbon::parse($iso)->setTimezone(rstZone())->format('H:i');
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

/** One `breaks` entry as the engine writes it: type `out` or `in` at a wall-clock time. */
function rstBreak(string $type, string $time): array
{
    return ['type' => $type, 'at' => rstAt($time)->toIso8601String()];
}

/**
 * A closed record with `metadata.breaks` written by hand, shift loaded. Used
 * only where no engine path writes the shape (an inverted pair, a pair that
 * touches, a backlog out of time order, a time that cannot be read).
 *
 * @param  list<array<string, mixed>>  $breaks
 * @param  array<string, mixed>  $shift
 */
function rstHand(array $breaks, string $in = '08:30', ?string $out = '17:30', array $shift = []): AttendanceRecord
{
    [$tenant, $employee, $model] = rstSetup($shift);
    AttendanceRecord::factory()->create([
        'tenant_id' => $tenant->id,
        'employee_id' => $employee->id,
        'shift_id' => $model->id,
        'date' => RST_DAY,
        'status' => AttendanceStatus::PRESENT,
        'check_in' => rstAt($in),
        'check_out' => $out === null ? null : rstAt($out),
        'metadata' => ['breaks' => $breaks],
    ]);

    return rstRecords($employee)[0];
}

/** The ISO instant of a wall-clock time on the test day. */
function rstIso(string $time): string
{
    return rstAt($time)->toIso8601String();
}

describe('review round: what the display ignores, and what it must not break on', function () {
    it('ignores an inverted absence pair, so the spans never overlap, while absencesIn keeps reporting it', function () {
        // Hand-written: the engine appends breaks in the order punched, and no path writes an `in` before its `out`.
        $record = rstHand([rstBreak('out', '13:30'), rstBreak('in', '12:30')]);

        expect(rstView($record)['spans'])->toBe([['08:30', '17:30']])
            ->and(AttendanceRecord::absencesIn($record->metadata, $record->check_in->getTimestamp(), $record->check_out->getTimestamp()))
            ->toBe([[rstAt('13:30')->getTimestamp(), rstAt('12:30')->getTimestamp()]]);
    });

    it('lists a plain-shift record whose break time cannot be read, with its one plain span', function () {
        // Hand-written: nothing the engine writes is unparseable.
        [$tenant, $employee, $shift] = rstSetup(['split_out_time' => null, 'split_in_time' => null]);
        AttendanceRecord::factory()->create([
            'tenant_id' => $tenant->id, 'employee_id' => $employee->id, 'shift_id' => $shift->id,
            'date' => RST_DAY, 'status' => AttendanceStatus::PRESENT,
            'check_in' => rstAt('08:30'), 'check_out' => rstAt('17:30'),
            'metadata' => ['breaks' => [['type' => 'out', 'at' => 'not a time'], ['type' => 'in', 'at' => rstIso('13:00')]]],
        ]);
        actingAsUser(['role' => UserRole::HR_ADMIN], $tenant);

        $row = test()->getJson(rstUrl($tenant, 'attendance?filter[date_from]='.RST_DAY))->assertOk()->json('data.0');

        expect($row['spans'])->toBe([['in' => '2026-12-07T05:30:00+00:00', 'out' => '2026-12-07T14:30:00+00:00']])
            ->and($row['segments'])->toBeNull();

        $record = rstRecords($employee)[0];
        expect(fn () => AttendanceRecord::absencesIn($record->metadata, 0, PHP_INT_MAX))->toThrow(InvalidFormatException::class);
    });

    it('reads an open record with an unreadable waiting break out as having none', function () {
        $record = rstHand([['type' => 'out', 'at' => 'not a time']], out: null);

        expect(rstView($record)['spans'])->toBe([['08:30', null]]);
    });

    it('gives a check-out that is not after the check-in no span and no segments, never an error', function () {
        // Hand-written: the engine refuses such a pair; only a bad import or correction could leave one.
        $record = rstHand([], in: '10:00', out: '09:00');

        expect(rstView($record))->toBe(['spans' => [], 'segments' => null])
            ->and(rstHand([], in: '10:00', out: '10:00')->presenceSpans())->toBe([]);
    });
});

/** [type, 'HH:MM'] pairs as `breaks` entries. */
function rstBreaks(array $pairs): array
{
    return array_map(fn (array $p): array => rstBreak($p[0], $p[1]), $pairs);
}

/** The record's late return and whether its second in sits exactly that far after split_in_time (13:30). */
function rstSecondInIsSplitInPlusLate(AttendanceRecord $record, int $late): bool
{
    return Carbon::parse($record->segmentTimes()['second_in'])->equalTo(rstAt('13:30')->addMinutes($late));
}

describe('review round: the return is the one the engine measures', function () {
    it('picks the engine\'s return on touching absences and on an out-of-order backlog', function (array $pairs) {
        // Hand-written: neither shape is one the live punch path writes.
        $record = rstHand(rstBreaks($pairs));
        $late = app(AttendanceEngine::class)->lateReturnMinutes($record, RST_ZONE);

        expect(rstView($record)['segments'])->toBe(['08:30', '12:00', '13:45', '17:30'])
            ->and($late)->toBe(15)
            ->and(rstSecondInIsSplitInPlusLate($record, $late))->toBeTrue();
    })->with([
        'touching absences' => [[['out', '12:00'], ['in', '13:45'], ['out', '13:45'], ['in', '14:00']]],
        'an out-of-order backlog' => [[['out', '12:00'], ['in', '13:45'], ['out', '13:40'], ['in', '14:00']]],
    ]);

    it('shows a morning shift\'s return and an arrival in the gap', function (array $punches, array $segments) {
        [, $employee] = rstLive($punches);
        $records = rstRecords($employee);

        expect($records)->toHaveCount(1)->and(rstView($records[0])['segments'])->toBe($segments);
    })->with([
        'out 11:30, back 12:45, out 13:00' => [[['check_in', '08:30'], ['check_out', '11:30'], ['check_in', '12:45'], ['check_out', '13:00']], ['08:30', '11:30', '12:45', '13:00']],
        'arrives 12:40, out 13:00' => [[['check_in', '12:40'], ['check_out', '13:00']], [null, null, '12:40', '13:00']],
    ]);

    it('puts a check-out exactly at split_in_time first out, and a return exactly at split_out_time the return', function (array $punches, array $segments) {
        [, $employee] = rstLive($punches);
        $record = rstRecords($employee)[0];

        expect(rstView($record)['segments'])->toBe($segments)
            ->and(app(AttendanceEngine::class)->lateReturnMinutes($record, RST_ZONE))->toBe(0);
    })->with([
        'out at 13:30 and no return' => [[['check_in', '08:30'], ['check_out', '13:30']], ['08:30', '13:30', null, null]],
        'back at 12:30 exactly' => [[['check_in', '08:30'], ['check_out', '11:30'], ['check_in', '12:30'], ['check_out', '17:30']], ['08:30', '11:30', '12:30', '17:30']],
    ]);

    it('moves the check-in of E2 into the recorded absence: only the second segment', function () {
        $record = rstClosedDay([['check_in', '08:30'], ['check_out', '12:30'], ['check_in', '13:50'], ['check_out', '17:30']], in: '12:40')[0];

        expect(rstView($record)['segments'])->toBe([null, null, '12:40', '17:30'])
            ->and($record->status)->toBe(AttendanceStatus::PRESENT);
    });

    it('moves the check-in of a morning-out day to 12:00: the return is still 13:50, 20 minutes late', function () {
        $record = rstClosedDay([['check_in', '08:30'], ['check_out', '11:30'], ['check_in', '13:50'], ['check_out', '17:30']], in: '12:00')[0];
        $late = app(AttendanceEngine::class)->lateReturnMinutes($record, RST_ZONE);

        expect(rstView($record)['segments'])->toBe(['12:00', null, '13:50', '17:30'])
            ->and($late)->toBe(20)
            ->and(rstSecondInIsSplitInPlusLate($record, $late))->toBeTrue();
    });
});

dataset('rst-agreement-days', [
    'E1 on time' => [fn () => rstRecords(rstLive([['check_in', '08:30'], ['check_out', '12:30'], ['check_in', '13:30'], ['check_out', '17:30']])[1])],
    'E2 back at 13:50' => [fn () => rstRecords(rstLive([['check_in', '08:30'], ['check_out', '12:30'], ['check_in', '13:50'], ['check_out', '17:30']])[1])],
    'out 11:30, back 14:05' => [fn () => rstRecords(rstLive([['check_in', '08:30'], ['check_out', '11:30'], ['check_in', '14:05'], ['check_out', '17:30']])[1])],
    'a tea break first, back at 13:45' => [fn () => rstRecords(rstLive([['check_in', '08:30'], ['check_out', '10:00'], ['check_in', '10:15'], ['check_out', '12:30'], ['check_in', '13:45'], ['check_out', '17:30']])[1])],
    'still in at 13:40' => [fn () => rstRecords(rstLive([['check_in', '08:30'], ['check_out', '12:30'], ['check_in', '13:40']])[1])],
    'two absences, the first return counts' => [fn () => rstRecords(rstLive([['check_in', '08:30'], ['check_out', '12:30'], ['check_in', '13:45'], ['check_out', '14:00'], ['check_in', '14:10'], ['check_out', '17:30']])[1])],
    'never back' => [fn () => rstRecords(rstLive([['check_in', '08:30'], ['check_out', '11:00']])[1])],
    'no midday punches' => [fn () => rstRecords(rstLive([['check_in', '08:30'], ['check_out', '17:30']])[1])],
    'back at 12:45, out 13:00' => [fn () => rstRecords(rstLive([['check_in', '08:30'], ['check_out', '11:30'], ['check_in', '12:45'], ['check_out', '13:00']])[1])],
    'back at exactly 12:30' => [fn () => rstRecords(rstLive([['check_in', '08:30'], ['check_out', '11:30'], ['check_in', '12:30'], ['check_out', '17:30']])[1])],
    'touching absences (by hand)' => [fn () => [rstHand(rstBreaks([['out', '12:00'], ['in', '13:45'], ['out', '13:45'], ['in', '14:00']]))]],
    'out-of-order backlog (by hand)' => [fn () => [rstHand(rstBreaks([['out', '12:00'], ['in', '13:45'], ['out', '13:40'], ['in', '14:00']]))]],
    'correction B: check-in moved to 12:00' => [fn () => rstClosedDay([['check_in', '08:30'], ['check_out', '11:30'], ['check_in', '13:50'], ['check_out', '17:30']], in: '12:00')],
    'correction A: check-in moved to 12:40' => [fn () => rstClosedDay([['check_in', '08:30'], ['check_out', '12:30'], ['check_in', '13:50'], ['check_out', '17:30']], in: '12:40')],
]);

describe('agreement with the engine, both directions', function () {
    it('shows a second in after split_in_time exactly when the engine counts a late return, by that much', function (array $records) {
        $engine = app(AttendanceEngine::class);
        $splitIn = rstAt('13:30');
        $splitOut = rstAt('12:30');

        foreach ($records as $record) {
            if ($record->check_in === null || $record->check_in->getTimestamp() >= $splitOut->getTimestamp()) {
                continue;
            }
            $late = $engine->lateReturnMinutes($record, RST_ZONE);
            $secondIn = $record->segmentTimes()['second_in'];
            $shownLate = $secondIn !== null && Carbon::parse($secondIn)->gt($splitIn);

            expect($shownLate)->toBe($late > 0);
            if ($shownLate) {
                expect((int) $splitIn->diffInMinutes(Carbon::parse($secondIn)))->toBe($late);
            }
        }
    })->with('rst-agreement-days');

    it('is the engine finding of plan section 8: a lone break_in with no break_out before it is a late return the display does not show', function () {
        // processBreak appends any break_in to an open record's `breaks`, with no `out` before it.
        [, $employee] = rstLive([['check_in', '08:30'], ['break_in', '13:50'], ['check_out', '17:30']]);
        $record = rstRecords($employee)[0];

        expect(array_column($record->metadata['breaks'], 'type'))->toBe(['in'])
            ->and(app(AttendanceEngine::class)->lateReturnMinutes($record, RST_ZONE))->toBe(20)
            ->and(rstView($record)['segments'])->toBe(['08:30', null, null, '17:30']);
    });
});

describe('review round: shapes of day', function () {
    it('shows a night split shift with all four punches', function () {
        [, $employee] = rstLive(
            [['check_in', '20:00'], ['check_out', '2026-12-08 00:00'], ['check_in', '2026-12-08 02:00'], ['check_out', '2026-12-08 06:00']],
            ['start_time' => '20:00', 'end_time' => '06:00', 'split_out_time' => '00:00', 'split_in_time' => '02:00', 'working_days' => '1,2,3,4,5,6,7'],
        );
        $records = rstRecords($employee);

        expect($records)->toHaveCount(1)
            ->and(rstView($records[0])['segments'])->toBe(['20:00', '00:00', '02:00', '06:00'])
            ->and($records[0]->segmentTimes()['second_in'])->toBe('2026-12-07T23:00:00+00:00');
    });

    it('reads the day in the tenant\'s own zone, not Addis Ababa\'s', function () {
        rstZone('Asia/Dubai');
        [, $employee] = rstLive([['check_in', '08:30'], ['check_out', '12:30'], ['check_in', '13:50'], ['check_out', '17:30']]);
        $record = rstRecords($employee)[0];

        expect(rstView($record)['segments'])->toBe(['08:30', '12:30', '13:50', '17:30'])
            ->and($record->segmentTimes()['second_in'])->toBe('2026-12-07T09:50:00+00:00')
            ->and(app(AttendanceEngine::class)->lateReturnMinutes($record, 'Asia/Dubai'))->toBe(20);
    });

    it('shows a waiting break out after the return as the second out while check_out is empty (owner decision of 2026-12-06: keep)', function () {
        [, $employee] = rstLive([['check_in', '08:30'], ['check_out', '12:30'], ['check_in', '13:30'], ['break_out', '15:00']]);
        $record = rstRecords($employee)[0];

        expect($record->check_out)->toBeNull()
            ->and(rstView($record))->toBe([
                'spans' => [['08:30', '12:30'], ['13:30', '15:00']],
                'segments' => ['08:30', '12:30', '13:30', '15:00'],
            ]);
    });
});
