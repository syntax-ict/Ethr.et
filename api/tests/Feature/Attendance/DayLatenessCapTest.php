<?php

declare(strict_types=1);

use App\Enums\AttendanceStatus;
use App\Enums\CorrectionKind;
use App\Enums\CorrectionStatus;
use App\Enums\UserRole;
use App\Models\AttendanceCorrection;
use App\Models\AttendanceRecord;
use App\Models\AttendanceSetting;
use App\Models\Employee;
use App\Models\Shift;
use App\Models\Tenant;
use App\Services\Attendance\CorrectionDecisionService;
use Carbon\Carbon;
use Illuminate\Testing\TestResponse;

/*
 * AR-LATE-02 for a day (R2, ruled by the owner through the development session
 * on 2026-12-01, amended 2026-12-02; no accountant has signed). From the work
 * date in `attendance.day_reading` (2027-01-01) the most a lateness decision
 * may deduct is the day's missed minutes, counting the approved and the pending
 * decisions on all the day's records, checked when it is filed and again when
 * it is approved. Before that date the cap stays the record's own.
 *
 * The day: in 08:25, out 10:00, and in again 13:01, out 17:30 on S1, with the
 * early record rated early_leave and the second late. After the date that is
 * 121 missed minutes (the 181 between the sessions less the 60 minute break);
 * before it, 721 over the two records (271 late, 450 early).
 */

beforeEach(function () {
    Carbon::setTestNow(Carbon::parse('2027-01-20 10:00', 'Africa/Addis_Ababa'));
});

afterEach(fn () => Carbon::setTestNow());

function dlcUrl(Tenant $tenant, string $path): string
{
    return "http://{$tenant->subdomain}.ethr.test/api/v1/{$path}";
}

function dlcAt(string $day, string $time): Carbon
{
    return Carbon::parse("$day $time", 'Africa/Addis_Ababa')->utc();
}

/** @return array{tenant: Tenant, employee: Employee, first: AttendanceRecord, second: AttendanceRecord} */
function dlcDay(string $day): array
{
    $tenant = createTenant();
    AttendanceSetting::updateOrCreate(['tenant_id' => $tenant->id], [
        ...AttendanceSetting::defaults(),
        'lateness_deduction_enabled' => true,
        'lateness_deduction_basis' => 'Work rules, clause 12',
    ]);
    $shift = Shift::factory()->create(['tenant_id' => $tenant->id, 'start_time' => '08:30', 'end_time' => '17:30', 'grace_minutes' => 15]);
    $employee = Employee::factory()->create(['tenant_id' => $tenant->id, 'hire_date' => '2025-01-01']);

    $make = fn (string $in, string $out, AttendanceStatus $status): AttendanceRecord => AttendanceRecord::factory()->create([
        'tenant_id' => $tenant->id,
        'employee_id' => $employee->id,
        'shift_id' => $shift->id,
        'date' => $day,
        'status' => $status,
        'check_in' => dlcAt($day, $in),
        'check_out' => dlcAt($day, $out),
    ]);

    return [
        'tenant' => $tenant,
        'employee' => $employee,
        'first' => $make('08:25', '10:00', AttendanceStatus::EARLY_LEAVE),
        'second' => $make('13:01', '17:30', AttendanceStatus::LATE),
    ];
}

function dlcFile(Tenant $tenant, AttendanceRecord $record, int $minutes): TestResponse
{
    return test()->postJson(dlcUrl($tenant, 'attendance/corrections'), [
        'kind' => 'lateness',
        'attendance_record_public_id' => $record->public_id,
        'deduct_minutes' => $minutes,
        'reason' => 'Left the site.',
    ]);
}

function dlcPending(Tenant $tenant, AttendanceRecord $record, int $minutes): AttendanceCorrection
{
    return AttendanceCorrection::factory()->create([
        'tenant_id' => $tenant->id,
        'attendance_record_id' => $record->id,
        'employee_id' => $record->employee_id,
        'kind' => CorrectionKind::LATENESS,
        'status' => CorrectionStatus::PENDING,
        'date' => $record->date->format('Y-m-d'),
        'proposed_check_in' => null,
        'proposed_check_out' => null,
        'deduct_minutes' => $minutes,
    ]);
}

describe('after the date', function () {
    it('refuses a decision above the day\'s missed minutes and accepts the day\'s figure (122 and 121)', function () {
        ['tenant' => $tenant, 'first' => $first] = dlcDay('2027-01-13');
        actingAsUser(['role' => UserRole::HR_ADMIN], $tenant);

        dlcFile($tenant, $first, 122)->assertStatus(422)->assertJsonValidationErrors('deduct_minutes');
        dlcFile($tenant, $first, 121)->assertCreated();
    });

    it('counts a decision already pending on the day\'s other record', function () {
        ['tenant' => $tenant, 'first' => $first, 'second' => $second] = dlcDay('2027-01-13');
        actingAsUser(['role' => UserRole::HR_ADMIN], $tenant);

        dlcFile($tenant, $first, 100)->assertCreated();

        dlcFile($tenant, $second, 22)->assertStatus(422)->assertJsonValidationErrors('deduct_minutes');
        dlcFile($tenant, $second, 21)->assertCreated();
    });

    it('counts a decision already approved on the day\'s other record', function () {
        ['tenant' => $tenant, 'first' => $first, 'second' => $second] = dlcDay('2027-01-13');
        $first->update(['metadata' => ['pay_deduct_minutes' => 100, 'lateness_correction_id' => 'earlier']]);
        actingAsUser(['role' => UserRole::HR_ADMIN], $tenant);

        dlcFile($tenant, $second, 22)->assertStatus(422)->assertJsonValidationErrors('deduct_minutes');
        dlcFile($tenant, $second, 21)->assertCreated();
    });

    it('refuses the second of two pending decisions when approving it would pass the day\'s figure', function () {
        ['tenant' => $tenant, 'first' => $first, 'second' => $second] = dlcDay('2027-01-13');
        $a = dlcPending($tenant, $first, 100);
        $b = dlcPending($tenant, $second, 100);

        actingAsUser(['role' => UserRole::FINANCE_ADMIN], $tenant);
        test()->putJson(dlcUrl($tenant, "attendance/corrections/{$a->public_id}/approve"))->assertOk();

        test()->putJson(dlcUrl($tenant, "attendance/corrections/{$b->public_id}/approve"))
            ->assertStatus(422)
            ->assertJsonPath('type', 'https://ethr.et/errors/lateness-above-day');

        expect($second->fresh()->metadata['pay_deduct_minutes'] ?? null)->toBeNull()
            ->and($b->fresh()->status)->toBe(CorrectionStatus::PENDING)
            ->and($first->fresh()->metadata['pay_deduct_minutes'] ?? null)->toBe(100);
    });

    it('lets two pending decisions that together fit the day both be approved', function () {
        ['tenant' => $tenant, 'first' => $first, 'second' => $second] = dlcDay('2027-01-13');
        $a = dlcPending($tenant, $first, 100);
        $b = dlcPending($tenant, $second, 21);

        actingAsUser(['role' => UserRole::FINANCE_ADMIN], $tenant);
        test()->putJson(dlcUrl($tenant, "attendance/corrections/{$a->public_id}/approve"))->assertOk();
        test()->putJson(dlcUrl($tenant, "attendance/corrections/{$b->public_id}/approve"))->assertOk();

        expect($second->fresh()->metadata['pay_deduct_minutes'] ?? null)->toBe(21);
    });
});

describe('before the date', function () {
    it('keeps the record\'s own cap: 450 early minutes on the first record, 271 late on the second', function () {
        ['tenant' => $tenant, 'first' => $first, 'second' => $second] = dlcDay('2026-10-13');
        actingAsUser(['role' => UserRole::HR_ADMIN], $tenant);

        dlcFile($tenant, $first, 451)->assertStatus(422)->assertJsonValidationErrors('deduct_minutes');
        dlcFile($tenant, $first, 450)->assertCreated();
        dlcFile($tenant, $second, 271)->assertCreated();
    });

    it('approves two pending decisions that each fit their record', function () {
        ['tenant' => $tenant, 'first' => $first, 'second' => $second] = dlcDay('2026-10-13');
        $a = dlcPending($tenant, $first, 450);
        $b = dlcPending($tenant, $second, 271);

        actingAsUser(['role' => UserRole::FINANCE_ADMIN], $tenant);
        test()->putJson(dlcUrl($tenant, "attendance/corrections/{$a->public_id}/approve"))->assertOk();
        test()->putJson(dlcUrl($tenant, "attendance/corrections/{$b->public_id}/approve"))->assertOk();
    });
});

describe('finding 7: a double click on one correction approves it once', function () {
    it('refuses, as for any decided correction, when the model passed in is stale and the database already says approved', function () {
        ['tenant' => $tenant, 'first' => $first] = dlcDay('2027-01-13');
        $stale = dlcPending($tenant, $first, 100);
        $finance = actingAsUser(['role' => UserRole::FINANCE_ADMIN], $tenant);
        $service = app(CorrectionDecisionService::class);

        expect($service->approveChecked($stale->fresh(), $finance))->toBeNull();
        $second = $service->approveChecked($stale, $finance);

        $approvals = collect($stale->fresh()->approval_chain ?? [])->where('action', 'approved')->count();

        expect($second?->type)->toBe('https://ethr.et/errors/invalid-state')
            ->and($first->fresh()->metadata['pay_deduct_minutes'])->toBe(100)
            ->and($approvals)->toBe(1);
    });
});

describe('the third review: the approval writes into fresh metadata', function () {
    it('keeps a key written on the record after the correction was loaded and adds pay_deduct_minutes', function () {
        ['tenant' => $tenant, 'first' => $first] = dlcDay('2027-01-13');
        $correction = dlcPending($tenant, $first, 100)->load('attendanceRecord');
        $finance = actingAsUser(['role' => UserRole::FINANCE_ADMIN], $tenant);
        AttendanceRecord::query()->whereKey($first->id)->update(['metadata' => json_encode(['written_meanwhile' => 'yes'])]);

        expect(app(App\Services\Attendance\CorrectionDecisionService::class)->approveChecked($correction, $finance))->toBeNull();

        $metadata = $first->fresh()->metadata;
        expect($metadata['pay_deduct_minutes'])->toBe(100)->and($metadata['written_meanwhile'])->toBe('yes');
    });
});
