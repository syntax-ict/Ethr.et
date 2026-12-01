<?php

declare(strict_types=1);

use App\Enums\LeaveStatus;
use App\Enums\UserRole;
use App\Jobs\RecountLeaveForHolidaysJob;
use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\Employee;
use App\Models\Holiday;
use App\Models\LeaveBalance;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\PayrollEntry;
use App\Models\PayrollRun;
use App\Models\Tenant;
use App\Notifications\LeaveRecountedNotification;
use App\Notifications\LeaveRecountSummaryNotification;
use App\Services\CurrentTenant;
use App\Services\Holiday\HolidayService;
use App\Services\Leave\LeaveHolidayRecount;
use App\Services\Leave\LeaveRecallService;
use Carbon\Carbon;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;

/*
 * LVR-DAYS-10 as built (docs/LEAVE-RULES.md item 23, Reading B, ruled
 * 2026-11-30): when a run adds a year's holiday rows after a request in that
 * year was counted, a request that has not started is recounted, the days go
 * back, and the employee and HR are told.
 *
 * The clock stands at 2026-12-15 09:00 UTC when a request is filed and at
 * 2027-01-01 01:30 UTC when the run adds the rows, as in the register's example:
 * Mon 2028-05-01 to Fri 2028-05-05, charged 5 before the 2028 rows exist.
 */

function rcntSetup(array $type = [], string $status = 'pending', string $start = '2028-05-01', string $end = '2028-05-05', int $days = 5): array
{
    Carbon::setTestNow(Carbon::parse('2026-12-15 09:00', 'UTC'));
    $tenant = createTenant(['timezone' => 'Africa/Addis_Ababa', 'settings' => ['leave_year' => 'gregorian', 'working_days' => [1, 2, 3, 4, 5]]]);
    $branch = Branch::factory()->create(['tenant_id' => $tenant->id]);
    $employee = Employee::factory()->create(['tenant_id' => $tenant->id, 'branch_id' => $branch->id, 'hire_date' => '2024-01-01', 'status' => 'confirmed']);
    $person = createUser(['role' => UserRole::EMPLOYEE, 'employee_id' => $employee->id], $tenant);
    $hr = createUser(['role' => UserRole::HR_ADMIN], $tenant);
    $leaveType = LeaveType::factory()->create([
        'tenant_id' => $tenant->id, 'code' => 'annual_rc', 'name' => 'Annual', 'is_paid' => true, 'default_days' => 16,
        'counts_calendar_days' => false, ...$type,
    ]);
    $leave = LeaveRequest::factory()->create([
        'tenant_id' => $tenant->id, 'employee_id' => $employee->id, 'leave_type_id' => $leaveType->id,
        'start_date' => $start, 'end_date' => $end, 'days' => $days, 'status' => $status === 'approved' ? LeaveStatus::APPROVED : LeaveStatus::PENDING,
    ]);
    $balance = LeaveBalance::query()->create([
        'tenant_id' => $tenant->id, 'employee_id' => $employee->id, 'leave_type_id' => $leaveType->id, 'year' => (int) substr($start, 0, 4),
        'entitled_days' => 16, 'used_days' => $status === 'approved' ? $days : 0, 'carried_days' => 0, 'pending_days' => $status === 'approved' ? 0 : $days,
    ]);

    return compact('tenant', 'branch', 'employee', 'person', 'hr', 'leaveType', 'leave', 'balance');
}

/** A holiday row as a run makes it (`$source` set) or as HR does by hand (null), made at `$at`. */
function rcntHoliday(Tenant $tenant, string $date, ?string $source, string $at = '2027-01-01 01:30', ?int $branchId = null, bool $active = true): Holiday
{
    Carbon::setTestNow(Carbon::parse($at, 'UTC'));

    return Holiday::factory()->create([
        'tenant_id' => $tenant->id, 'branch_id' => $branchId, 'date' => $date, 'name' => 'Holiday '.$date,
        'recurring' => false, 'is_active' => $active, 'source' => $source,
    ]);
}

function rcntRun(Tenant $tenant, int $year = 2028, string $at = '2027-01-01 01:30'): array
{
    Carbon::setTestNow(Carbon::parse($at, 'UTC'));
    app(CurrentTenant::class)->set($tenant);

    return app(LeaveHolidayRecount::class)->forYear($tenant->id, $year);
}

afterEach(fn () => Carbon::setTestNow());

it('recounts a pending request when a run adds the rows, gives the days back and tells the employee', function () {
    Notification::fake();
    $w = rcntSetup();
    rcntHoliday($w['tenant'], '2028-05-01', 'roll_forward');
    rcntHoliday($w['tenant'], '2028-05-05', 'auto_detect');
    $updatedBefore = $w['leave']->fresh()->updated_at;

    $summary = rcntRun($w['tenant']);

    $leave = $w['leave']->fresh();
    expect((float) $leave->days)->toBe(3.0)
        ->and($leave->status)->toBe(LeaveStatus::PENDING)
        ->and($leave->days_counted_at)->not->toBeNull()
        ->and($leave->updated_at->gt($updatedBefore))->toBeTrue()
        ->and((float) $w['balance']->fresh()->pending_days)->toBe(3.0)
        ->and($summary['changed'])->toHaveCount(1)
        ->and($summary['days_given_back'])->toBe(2.0);

    $audit = AuditLog::query()->where('action', 'leave.recounted')->first();
    expect($audit)->not->toBeNull()
        ->and($audit->user_id)->toBeNull()
        ->and((float) ($audit->payload['days_before'] ?? 0))->toBe(5.0)
        ->and((float) ($audit->payload['days_after'] ?? 0))->toBe(3.0)
        ->and($audit->payload['cancelled'] ?? null)->toBeFalse();

    Notification::assertSentTo($w['person'], LeaveRecountedNotification::class);
});

it('recounts an approved request and lowers used days, not pending', function () {
    Notification::fake();
    $w = rcntSetup(status: 'approved');
    rcntHoliday($w['tenant'], '2028-05-01', 'roll_forward');
    rcntHoliday($w['tenant'], '2028-05-05', 'roll_forward');

    rcntRun($w['tenant']);

    $balance = $w['balance']->fresh();
    expect((float) $w['leave']->fresh()->days)->toBe(3.0)
        ->and((float) $balance->used_days)->toBe(3.0)
        ->and((float) $balance->pending_days)->toBe(0.0);
});

it('changes nothing on a second run', function () {
    Notification::fake();
    $w = rcntSetup();
    rcntHoliday($w['tenant'], '2028-05-01', 'roll_forward');
    rcntHoliday($w['tenant'], '2028-05-05', 'roll_forward');

    rcntRun($w['tenant']);
    $second = rcntRun($w['tenant'], at: '2027-02-01 01:30');

    expect((float) $w['leave']->fresh()->days)->toBe(3.0)
        ->and((float) $w['balance']->fresh()->pending_days)->toBe(3.0)
        ->and($second['changed'])->toBe([]);
    expect(AuditLog::query()->where('action', 'leave.recounted')->count())->toBe(1);
    Notification::assertSentToTimes($w['person'], LeaveRecountedNotification::class, 1);
});

it('does not recount for a holiday HR added by hand', function () {
    Notification::fake();
    $w = rcntSetup();
    rcntHoliday($w['tenant'], '2028-05-03', null);

    $summary = rcntRun($w['tenant']);

    expect((float) $w['leave']->fresh()->days)->toBe(5.0)
        ->and((float) $w['balance']->fresh()->pending_days)->toBe(5.0)
        ->and($summary['changed'])->toBe([]);
    Notification::assertNothingSent();
});

it('counts a date once when two run rows share it, and ignores a date that was a holiday when it was filed', function () {
    Notification::fake();
    // Stored 4: filed with a hand holiday on Monday 1 May already there.
    $w = rcntSetup(days: 4);
    rcntHoliday($w['tenant'], '2028-05-01', null, '2026-12-01 09:00');
    rcntHoliday($w['tenant'], '2028-05-01', 'roll_forward');
    rcntHoliday($w['tenant'], '2028-05-05', 'roll_forward');
    rcntHoliday($w['tenant'], '2028-05-05', 'auto_detect');

    rcntRun($w['tenant']);

    // 4 - one new date (Friday 5 May, in two rows) = 3. Monday 1 May was already a holiday.
    expect((float) $w['leave']->fresh()->days)->toBe(3.0)
        ->and((float) $w['balance']->fresh()->pending_days)->toBe(3.0);
});

it('gives nothing back for a new holiday on a day the person did not work', function () {
    Notification::fake();
    $w = rcntSetup(start: '2028-05-01', end: '2028-05-07', days: 5);
    // Saturday 6 May: a rest day when it was filed.
    rcntHoliday($w['tenant'], '2028-05-06', 'roll_forward');

    $summary = rcntRun($w['tenant']);

    expect((float) $w['leave']->fresh()->days)->toBe(5.0)
        ->and($summary['changed'])->toBe([]);
});

it('never recounts below what a fresh count gives', function () {
    Notification::fake();
    // Stored 2 although the span holds 5 working days (ended early by a recall, say): the count cannot go under a fresh one.
    $w = rcntSetup(days: 2);
    rcntHoliday($w['tenant'], '2028-05-01', 'roll_forward');

    rcntRun($w['tenant']);

    // stored 2, late 1, fresh 4 (5 working days - 1 holiday): max(2 - 1, 4) = 4, min(2, 4) = 2.
    expect((float) $w['leave']->fresh()->days)->toBe(2.0);
});

it('skips a request in a closed payroll period and reports it', function () {
    Notification::fake();
    $w = rcntSetup();
    rcntHoliday($w['tenant'], '2028-05-01', 'roll_forward');
    $run = PayrollRun::factory()->create(['tenant_id' => $w['tenant']->id, 'status' => 'approved', 'period_start' => '2028-05-01', 'period_end' => '2028-05-31']);
    PayrollEntry::factory()->create(['tenant_id' => $w['tenant']->id, 'payroll_run_id' => $run->id, 'employee_id' => $w['employee']->id]);

    $summary = rcntRun($w['tenant']);

    expect((float) $w['leave']->fresh()->days)->toBe(5.0)
        ->and($summary['changed'])->toBe([])
        ->and($summary['skipped'])->toHaveCount(1)
        ->and($summary['skipped'][0]['reason'])->toBe('payroll_closed');
    Notification::assertSentTo($w['hr'], LeaveRecountSummaryNotification::class);
    Notification::assertNotSentTo($w['person'], LeaveRecountedNotification::class);
});

it('leaves a calendar-days type alone', function () {
    Notification::fake();
    $w = rcntSetup(['counts_calendar_days' => true, 'code' => 'maternity_rc'], days: 5);
    rcntHoliday($w['tenant'], '2028-05-01', 'roll_forward');

    rcntRun($w['tenant']);

    expect((float) $w['leave']->fresh()->days)->toBe(5.0);
});

it('does not change a request that has started, and lists it for HR', function () {
    Notification::fake();
    $w = rcntSetup(start: '2027-01-04', end: '2027-01-08', days: 5);
    rcntHoliday($w['tenant'], '2027-01-07', 'roll_forward', '2027-01-05 09:00');

    $summary = rcntRun($w['tenant'], 2027, '2027-01-05 10:00');

    expect((float) $w['leave']->fresh()->days)->toBe(5.0)
        ->and((float) $w['balance']->fresh()->pending_days)->toBe(5.0)
        ->and($w['leave']->fresh()->days_counted_at)->toBeNull()
        ->and($summary['changed'])->toBe([])
        ->and($summary['started'])->toHaveCount(1);
    Notification::assertSentTo($w['hr'], LeaveRecountSummaryNotification::class);
});

it('does not touch another organisation', function () {
    Notification::fake();
    $a = rcntSetup();
    $b = rcntSetup();
    rcntHoliday($a['tenant'], '2028-05-01', 'roll_forward');
    // Organisation B has rows too, made by a run, but the recount is for A.

    rcntHoliday($b['tenant'], '2028-05-01', 'roll_forward');
    rcntRun($a['tenant']);

    expect((float) $a['leave']->fresh()->days)->toBe(4.0)
        ->and((float) LeaveRequest::query()->withoutGlobalScopes()->find($b['leave']->id)->days)->toBe(5.0);
});

it('cancels a request that has no day left and closes its approval', function () {
    Notification::fake();
    $w = rcntSetup(start: '2028-05-01', end: '2028-05-01', days: 1);
    rcntHoliday($w['tenant'], '2028-05-01', 'roll_forward');

    $summary = rcntRun($w['tenant']);

    $leave = $w['leave']->fresh();
    expect($leave->status)->toBe(LeaveStatus::CANCELLED)
        ->and((float) $w['balance']->fresh()->pending_days)->toBe(0.0)
        ->and($summary['changed'][0]['cancelled'])->toBeTrue()
        ->and($leave->approvalInstance?->status)->not->toBe('pending');
    $audit = AuditLog::query()->where('action', 'leave.recounted')->first();
    expect($audit->payload['cancelled'] ?? null)->toBeTrue();
});

it('never takes a balance below zero', function () {
    Notification::fake();
    $w = rcntSetup();
    $w['balance']->update(['pending_days' => 1]);
    rcntHoliday($w['tenant'], '2028-05-01', 'roll_forward');
    rcntHoliday($w['tenant'], '2028-05-05', 'roll_forward');

    rcntRun($w['tenant']);

    expect((float) $w['balance']->fresh()->pending_days)->toBe(0.0);
});

it('ignores a holiday of another branch and an inactive one', function () {
    Notification::fake();
    $w = rcntSetup();
    $other = Branch::factory()->create(['tenant_id' => $w['tenant']->id]);
    rcntHoliday($w['tenant'], '2028-05-01', 'roll_forward', branchId: $other->id);
    rcntHoliday($w['tenant'], '2028-05-02', 'roll_forward', active: false);

    $summary = rcntRun($w['tenant']);

    expect((float) $w['leave']->fresh()->days)->toBe(5.0)
        ->and($summary['changed'])->toBe([]);
});

it('goes on to the next request when one cannot be recounted', function () {
    Notification::fake();
    $w = rcntSetup();
    rcntHoliday($w['tenant'], '2028-05-01', 'roll_forward');
    // A second person whose record is gone, filed on the same day as the first request.
    Carbon::setTestNow(Carbon::parse('2026-12-15 09:00', 'UTC'));
    $gone = Employee::factory()->create(['tenant_id' => $w['tenant']->id, 'hire_date' => '2024-01-01', 'status' => 'confirmed']);
    LeaveRequest::factory()->create([
        'tenant_id' => $w['tenant']->id, 'employee_id' => $gone->id, 'leave_type_id' => $w['leaveType']->id,
        'start_date' => '2028-05-01', 'end_date' => '2028-05-05', 'days' => 5, 'status' => LeaveStatus::PENDING,
    ]);
    $gone->delete();

    $summary = rcntRun($w['tenant']);

    expect((float) $w['leave']->fresh()->days)->toBe(4.0)
        ->and($summary['changed'])->toHaveCount(1)
        ->and($summary['skipped'])->toHaveCount(1);
});

it('sends HR one summary, to those who hold leave.adjustBalance over the whole organisation', function () {
    Notification::fake();
    $w = rcntSetup();
    $branchHr = createScopedUser($w['tenant'], null, 'branch', ['leave.adjustBalance']);
    $finance = createUser(['role' => UserRole::FINANCE_ADMIN], $w['tenant']);
    rcntHoliday($w['tenant'], '2028-05-01', 'roll_forward');

    rcntRun($w['tenant']);

    Notification::assertSentToTimes($w['hr'], LeaveRecountSummaryNotification::class, 1);
    Notification::assertNotSentTo($w['person'], LeaveRecountSummaryNotification::class);
    Notification::assertNotSentTo($branchHr, LeaveRecountSummaryNotification::class);
    Notification::assertNotSentTo($finance, LeaveRecountSummaryNotification::class);
    Notification::assertSentTo($w['hr'], LeaveRecountSummaryNotification::class, function (LeaveRecountSummaryNotification $n) use ($w) {
        $data = $n->toArray($w['hr']);

        return ($data['message_params']['changed'] ?? null) === 1;
    });
});

it('sends no summary when there is nothing to say', function () {
    Notification::fake();
    $w = rcntSetup();

    rcntRun($w['tenant']);

    Notification::assertNothingSent();
});

it('lists no more than fifty lines in the summary', function () {
    Notification::fake();
    $w = rcntSetup();
    Carbon::setTestNow(Carbon::parse('2026-12-15 09:00', 'UTC'));
    for ($i = 0; $i < 54; $i++) {
        $e = Employee::factory()->create(['tenant_id' => $w['tenant']->id, 'hire_date' => '2024-01-01', 'status' => 'confirmed']);
        LeaveRequest::factory()->create([
            'tenant_id' => $w['tenant']->id, 'employee_id' => $e->id, 'leave_type_id' => $w['leaveType']->id,
            'start_date' => '2028-05-01', 'end_date' => '2028-05-05', 'days' => 5, 'status' => LeaveStatus::PENDING,
        ]);
    }
    rcntHoliday($w['tenant'], '2028-05-01', 'roll_forward');

    rcntRun($w['tenant']);

    Notification::assertSentTo($w['hr'], LeaveRecountSummaryNotification::class, function (LeaveRecountSummaryNotification $n) use ($w) {
        $mail = $n->toMail($w['hr']);

        // Intro and totals, the heading, 50 request lines, and one line saying how many more.
        return ($n->toArray($w['hr'])['message_params']['changed'] ?? null) === 55
            && count($mail->introLines) === 2 + 1 + 50 + 1;
    });
});

it('is run by the roll-forward itself, for the year it rolled into', function () {
    Notification::fake();
    $w = rcntSetup();
    Carbon::setTestNow(Carbon::parse('2027-01-01 01:30', 'UTC'));
    app(CurrentTenant::class)->set($w['tenant']);

    app(HolidayService::class)->rollForward($w['tenant']->id, 2028);

    expect((float) $w['leave']->fresh()->days)->toBe(3.0)
        ->and((float) $w['balance']->fresh()->pending_days)->toBe(3.0);
    expect(Holiday::query()->whereDate('date', '2028-05-01')->value('source'))->toBe('roll_forward');
});

it('marks the rows autoDetect creates, and not the ones HR adds', function () {
    $w = rcntSetup();
    app(CurrentTenant::class)->set($w['tenant']);

    app(HolidayService::class)->autoDetect($w['tenant']->id, 2028);
    expect(Holiday::query()->whereYear('date', 2028)->pluck('source')->unique()->all())->toBe(['auto_detect']);

    test()->actingAs($w['hr'])
        ->postJson("http://{$w['tenant']->subdomain}.ethr.test/api/v1/holidays", ['name' => 'Company day', 'date' => '2028-06-15', 'recurring' => false, 'is_active' => true])
        ->assertCreated()
        ->assertJsonMissingPath('source');
    expect(Holiday::query()->where('name', 'Company day')->value('source'))->toBeNull();
});

it('marks the rows a roll-forward copies', function () {
    $w = rcntSetup();
    app(CurrentTenant::class)->set($w['tenant']);
    Holiday::factory()->create(['tenant_id' => $w['tenant']->id, 'date' => '2027-06-15', 'name' => 'Founders day', 'recurring' => true, 'is_estimated' => false, 'ethiopian_calendar' => false]);

    app(HolidayService::class)->rollForward($w['tenant']->id, 2028);

    expect(Holiday::query()->where('name', 'Founders day')->whereYear('date', 2028)->value('source'))->toBe('roll_forward');
});

it('queues the recount when HR runs auto-detect, with the response as it was', function () {
    Queue::fake();
    $w = rcntSetup();

    test()->actingAs($w['hr'])
        ->postJson("http://{$w['tenant']->subdomain}.ethr.test/api/v1/holidays/auto-detect", ['year' => 2028])
        ->assertOk()
        ->assertJsonStructure(['year', 'created'])
        ->assertJsonCount(2);

    Queue::assertPushed(RecountLeaveForHolidaysJob::class, 1);
});

it('sets the tenant itself when the job runs on a worker', function () {
    Notification::fake();
    $w = rcntSetup();
    rcntHoliday($w['tenant'], '2028-05-01', 'roll_forward');
    app(CurrentTenant::class)->forget();

    (new RecountLeaveForHolidaysJob($w['tenant']->id, 2028))->handle(app(CurrentTenant::class), app(LeaveHolidayRecount::class));

    expect((float) LeaveRequest::query()->withoutGlobalScopes()->find($w['leave']->id)->days)->toBe(4.0);
});

it('refuses to run for a tenant that is not the current one', function () {
    $w = rcntSetup();
    $other = Tenant::factory()->create();

    expect(fn () => app(LeaveHolidayRecount::class)->forYear($other->id, 2028))->toThrow(LogicException::class);
});

it('stamps the day count when a request is filed', function () {
    Notification::fake();
    $w = rcntSetup();
    Carbon::setTestNow(Carbon::parse('2026-12-16 09:00', 'UTC'));

    $response = test()->actingAs($w['person'])
        ->postJson("http://{$w['tenant']->subdomain}.ethr.test/api/v1/leave/request", [
            'leave_type_public_id' => $w['leaveType']->public_id, 'start_date' => '2028-06-05', 'end_date' => '2028-06-09', 'reason' => 'x',
        ])->assertCreated();

    $filed = LeaveRequest::query()->where('public_id', $response->json('public_id'))->firstOrFail();
    expect($filed->days_counted_at?->toDateTimeString())->toBe('2026-12-16 09:00:00');
});

it('refuses a recall when a recount changed the days after they were read', function () {
    Notification::fake();
    $w = rcntSetup(status: 'approved');
    $stale = LeaveRequest::query()->with(['employee', 'leaveType'])->find($w['leave']->id);
    // The recount commits between the read and the lock.
    $w['leave']->forceFill(['days' => 3])->save();
    $w['balance']->update(['used_days' => 3]);

    $by = createUser(['role' => UserRole::HR_ADMIN], $w['tenant']);
    $done = app(LeaveRecallService::class)->recall($stale, $by, Carbon::parse('2028-05-03'), 'x');

    expect($done)->toBeFalse()
        ->and((float) $w['balance']->fresh()->used_days)->toBe(3.0)
        ->and((float) $w['leave']->fresh()->days)->toBe(3.0);
});

it('stamps the day count when a recall rewrites it', function () {
    Notification::fake();
    $w = rcntSetup(status: 'approved');
    $by = createUser(['role' => UserRole::HR_ADMIN], $w['tenant']);
    Carbon::setTestNow(Carbon::parse('2028-05-02 09:00', 'UTC'));

    $done = app(LeaveRecallService::class)->recall($w['leave']->fresh(), $by, Carbon::parse('2028-05-03'), 'x');

    expect($done)->toBeTrue()
        ->and($w['leave']->fresh()->days_counted_at?->toDateTimeString())->toBe('2028-05-02 09:00:00');
});

it('does not give back twice when a recall follows a recount', function () {
    Notification::fake();
    $w = rcntSetup(status: 'approved');
    rcntHoliday($w['tenant'], '2028-05-01', 'roll_forward');
    rcntHoliday($w['tenant'], '2028-05-05', 'roll_forward');
    rcntRun($w['tenant']);
    Carbon::setTestNow(Carbon::parse('2028-05-02 09:00', 'UTC'));
    $by = createUser(['role' => UserRole::HR_ADMIN], $w['tenant']);

    app(LeaveRecallService::class)->recall($w['leave']->fresh(), $by, Carbon::parse('2028-05-03'), 'x');

    // Stored 3 after the recount; kept Tuesday and Wednesday = 2; 1 goes back.
    expect((float) $w['balance']->fresh()->used_days)->toBe(2.0);
});
