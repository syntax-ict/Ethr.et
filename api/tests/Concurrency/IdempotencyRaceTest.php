<?php

declare(strict_types=1);

use App\Enums\LeaveStatus;
use App\Enums\UserRole;
use App\Models\Employee;
use App\Models\LeaveBalance;
use App\Models\LeaveType;
use App\Models\PayrollRun;
use App\Models\Tenant;
use App\Services\Leave\LeaveBalanceService;
use App\Services\Leave\LeaveYear;
use App\Services\Payroll\BankExportService;
use App\Services\Payroll\PayrollEngine;
use Carbon\Carbon;
use Database\Seeders\PermissionSeeder;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\IdempotencyFixtures as Fx;
use Tests\Support\IdempotencyLeaveFixtures as Leave;
use Tests\Support\IdempotencyRace as Race;

/**
 * Payroll and leave writes that reach the server in the same instant (accuracy
 * session, section 8, rows 4, 5 and 6).
 *
 * Each case starts one PHP process per request or job (action-child.php), holds
 * them at a barrier and releases them together, then reads what the database
 * holds. A race that comes out wrong and is not yet fixed is a finding: the
 * test is marked incomplete with the figures it saw, so the gate stays green and
 * the figures are in the output. Where the guard holds, or the defect is fixed,
 * the case asserts it.
 *
 * Run with `./scripts/gates.sh concurrency`; phpunit.concurrency.xml says why
 * this cannot be a Feature test.
 */
beforeEach(function () {
    Race::guard();

    static $prepared = false;
    if (! $prepared) {
        Artisan::call('migrate', ['--force' => true]);
        // The Concurrency suite does not seed; the HTTP routes need the permissions.
        (new PermissionSeeder)->run();
        $prepared = true;
    }
});

/** A processed payroll run for a tenant of its own, and the one admin who processed it. */
function idemRacePayrollRun(): array
{
    $tenant = createTenant(['subdomain' => 'idem-'.strtolower(Str::random(10))]);
    $admin = createUser(['role' => UserRole::TENANT_ADMIN], $tenant);
    $employee = Fx::employeeWithBalances($tenant);
    $run = Fx::processRun($tenant, $admin->id);

    return compact('tenant', 'admin', 'employee', 'run');
}

function idemRaceAuditCount(int $tenantId, string $action): int
{
    return DB::table('audit_log')->where('tenant_id', $tenantId)->where('action', $action)->count();
}

/** @return list<int> The HTTP statuses the children got, sorted. */
function idemRaceStatuses(array $results, ?int $userId = null, ?string $urlPart = null): array
{
    return collect($results)
        ->filter(fn (array $r) => ($userId === null || $r['job']['user_id'] === $userId)
            && ($urlPart === null || str_contains($r['job']['url'], $urlPart)))
        ->map(fn (array $r) => $r['out']['status'] ?? -1)
        ->sort()->values()->all();
}

it('releases pay once when two approvals of the same payroll run reach the server together', function () {
    $fixtures = array_map(fn () => idemRacePayrollRun(), range(1, 4));

    $jobs = [];
    foreach ($fixtures as $f) {
        foreach ([1, 2] as $attempt) {
            $jobs[] = Race::http('PUT', Fx::runUrl($f['tenant'], $f['run'], 'approve'), $f['admin']->id, [], Fx::apiUrl($f['tenant'], "payroll/runs/{$f['run']->public_id}"));
        }
    }

    $results = Race::run($jobs);
    expect(Race::failures($results))->toBe([]);

    foreach ($fixtures as $f) {
        $tenantId = $f['tenant']->id;
        $statuses = idemRaceStatuses($results, $f['admin']->id);

        expect(DB::table('payroll_runs')->where('id', $f['run']->id)->value('status'))->toBe('approved');
        expect((int) DB::table('employee_loans')->where('employee_id', $f['employee']->id)->value('remaining_cents'))->toBe(220000);
        expect((int) DB::table('employee_cost_sharing')->where('employee_id', $f['employee']->id)->value('outstanding_cents'))->toBe(4920000);
        expect(idemRaceAuditCount($tenantId, 'payroll.balances_applied'))->toBe(1);
        expect($statuses)->toBe([200, 422], "tenant {$tenantId} answered ".json_encode($statuses));
    }
});

it('writes one set of entries when two ProcessPayrollJob handles of the same run reach the database together', function () {
    $tenant = createTenant(['subdomain' => 'idem-'.strtolower(Str::random(10))]);
    $admin = createUser(['role' => UserRole::TENANT_ADMIN], $tenant);
    $people = 40;
    foreach (range(1, $people) as $i) {
        Fx::employeeWithBalances($tenant);
    }
    $run = app(PayrollEngine::class)->begin($tenant->id, Carbon::parse('2026-06-01'), Carbon::parse('2026-06-30'), $admin->id)->run;

    $results = Race::run(array_fill(0, 2, ['action' => 'process_job', 'run_id' => $run->id, 'tenant_id' => $tenant->id]));
    expect(Race::failures($results))->toBe([]);

    $entries = DB::table('payroll_entries')->where('payroll_run_id', $run->id)->count();
    $distinct = DB::table('payroll_entries')->where('payroll_run_id', $run->id)->distinct()->count('employee_id');
    $row = DB::table('payroll_runs')->where('id', $run->id)->first();

    expect($entries)->toBe($people)
        ->and($distinct)->toBe($people)
        ->and((int) $row->employee_count)->toBe($people)
        ->and((int) $row->gross_total_cents)->toBe($people * 800000)
        ->and($row->status)->toBe('completed')
        ->and(idemRaceAuditCount($tenant->id, 'payroll.processed'))->toBe(1);

    // The read-back IDEM-01 lacked: what the raced run pays, released, exported
    // and given back, read from the database and from the real service calls.
    $freshRun = fn () => PayrollRun::query()->findOrFail($run->id);

    app(PayrollEngine::class)->approve($freshRun(), $admin->id);

    $loans = DB::table('employee_loans')->where('tenant_id', $tenant->id)->pluck('remaining_cents')->map(fn ($v) => (int) $v)->all();
    $costSharing = DB::table('employee_cost_sharing')->where('tenant_id', $tenant->id)->pluck('outstanding_cents')->map(fn ($v) => (int) $v)->all();
    $applied = DB::table('audit_log')->where('tenant_id', $tenant->id)->where('action', 'payroll.balances_applied')->get();

    expect(DB::table('payroll_runs')->where('id', $run->id)->value('status'))->toBe('approved')
        ->and(count(array_filter($loans, fn (int $v) => $v === 220000)))->toBe($people)
        ->and($loans)->toHaveCount($people)
        ->and(count(array_filter($costSharing, fn (int $v) => $v === 4920000)))->toBe($people)
        ->and($costSharing)->toHaveCount($people)
        ->and($applied)->toHaveCount(1)
        ->and(count(json_decode((string) $applied->first()->payload, true)['movements']))->toBe(2 * $people);

    $csv = app(BankExportService::class)->generateCsv($freshRun());
    $lines = array_values(array_filter(explode("\r\n", $csv), fn (string $l) => $l !== ''));
    $codes = array_map(fn (string $l) => str_getcsv($l)[0], array_slice($lines, 1));
    expect($lines)->toHaveCount($people + 1)
        ->and(array_unique($codes))->toHaveCount($people);

    app(PayrollEngine::class)->void($freshRun(), $admin->id, 'race read-back');

    $loans = DB::table('employee_loans')->where('tenant_id', $tenant->id)->pluck('remaining_cents')->map(fn ($v) => (int) $v)->all();
    $costSharing = DB::table('employee_cost_sharing')->where('tenant_id', $tenant->id)->pluck('outstanding_cents')->map(fn ($v) => (int) $v)->all();
    expect(count(array_filter($loans, fn (int $v) => $v === 240000)))->toBe($people)
        ->and($loans)->toHaveCount($people)
        ->and(count(array_filter($costSharing, fn (int $v) => $v === 5000000)))->toBe($people)
        ->and($costSharing)->toHaveCount($people);
});

// failed() runs in another worker when a job's reservation lapsed, so it can
// meet a live handle of the same run. The two must take the run row's lock in
// the same order (run row first, entries second), or they deadlock, or
// failed() deletes the entries of a handle that just completed.
it('leaves a run failed with no entries or completed with one full set when failed() races a live handle', function () {
    $people = 110;
    $fixtures = [];
    foreach ([150, 600, 1500, 3000] as $delay) {
        $tenant = createTenant(['subdomain' => 'idem-'.strtolower(Str::random(10))]);
        $admin = createUser(['role' => UserRole::TENANT_ADMIN], $tenant);
        foreach (range(1, $people) as $i) {
            Fx::employeeWithBalances($tenant);
        }
        $run = app(PayrollEngine::class)->begin($tenant->id, Carbon::parse('2026-06-01'), Carbon::parse('2026-06-30'), $admin->id)->run;
        $fixtures[] = compact('tenant', 'run', 'delay');
    }

    $jobs = [];
    foreach ($fixtures as $f) {
        $jobs[] = ['action' => 'process_job', 'run_id' => $f['run']->id, 'tenant_id' => $f['tenant']->id];
        $jobs[] = ['action' => 'fail_job', 'run_id' => $f['run']->id, 'tenant_id' => $f['tenant']->id, 'delay_ms' => $f['delay']];
    }

    $results = Race::run($jobs);
    expect(Race::failures($results))->toBe([]);

    foreach ($fixtures as $f) {
        $tenantId = $f['tenant']->id;
        $runId = $f['run']->id;
        $row = DB::table('payroll_runs')->where('id', $runId)->first();
        $entries = DB::table('payroll_entries')->where('payroll_run_id', $runId)->count();
        $distinct = DB::table('payroll_entries')->where('payroll_run_id', $runId)->distinct()->count('employee_id');
        $processed = idemRaceAuditCount($tenantId, 'payroll.processed');
        $failed = idemRaceAuditCount($tenantId, 'payroll.failed');
        $seen = "delay {$f['delay']} ms: status {$row->status}, entries {$entries}, distinct {$distinct}, employee_count {$row->employee_count}, processed {$processed}, failed {$failed}";

        expect(in_array($row->status, ['completed', 'failed'], true))->toBeTrue($seen);

        if ($row->status === 'failed') {
            expect($entries)->toBe(0, $seen)
                ->and($processed)->toBe(0, $seen)
                ->and($failed)->toBe(1, $seen);
        } else {
            expect($entries)->toBe($people, $seen)
                ->and($distinct)->toBe($people, $seen)
                ->and((int) $row->employee_count)->toBe($people, $seen)
                ->and($processed)->toBe(1, $seen)
                ->and($failed)->toBe(0, $seen);
        }
    }
});

it('takes the days once when two decisions on the same leave request reach the server together', function () {
    $pairs = [];
    foreach (['approve', 'approve', 'approve', 'reject'] as $second) {
        $f = Leave::tenant();
        $days = Leave::days($f['employee']);
        $balance = Leave::balance($f['employee'], $f['type'], pending: $days + 2);
        $request = Leave::request($f['employee'], $f['type'], LeaveStatus::PENDING, $days);
        $pairs[] = $f + ['days' => $days, 'balance' => $balance, 'request' => $request, 'second' => $second];
    }

    $jobs = [];
    foreach ($pairs as $p) {
        $warm = Leave::url($p['tenant'], "leave/{$p['request']->public_id}");
        $jobs[] = Race::http('PUT', Leave::url($p['tenant'], "leave/{$p['request']->public_id}/approve"), $p['hr']->id, [], $warm);
        $jobs[] = $p['second'] === 'approve'
            ? Race::http('PUT', Leave::url($p['tenant'], "leave/{$p['request']->public_id}/approve"), $p['hr']->id, [], $warm)
            : Race::http('PUT', Leave::url($p['tenant'], "leave/{$p['request']->public_id}/reject"), $p['hr']->id, ['reason' => 'Busy week'], $warm);
    }

    $results = Race::run($jobs);
    expect(Race::failures($results))->toBe([]);

    foreach ($pairs as $p) {
        $balance = DB::table('leave_balances')->where('id', $p['balance']->id)->first();
        $status = DB::table('leave_requests')->where('id', $p['request']->id)->value('status');
        $statuses = idemRaceStatuses($results, $p['hr']->id, $p['request']->public_id);

        // One decision wins. The other is refused with 422 (or 403, from the
        // policy) when it read the request after the winner committed, and is
        // answered 200 with the winner's outcome when it passed those checks
        // first and found the request decided under the lock: nothing is done
        // and nothing is logged. All three are seen from run to run; none
        // moves the balance twice.
        $answers = collect($results)
            ->filter(fn (array $r) => str_contains($r['job']['url'], $p['request']->public_id))
            ->map(fn (array $r) => basename($r['job']['url']).':'.($r['out']['status'] ?? 'none'))
            ->all();
        expect($statuses)->each->toBeIn([200, 403, 422], "{$p['second']} pair answered ".json_encode($answers));
        expect($statuses)->toContain(200);
        expect((float) $balance->pending_days)->toBe(2.0, "{$p['second']} pair: the two other pending days moved");
        if ($status === LeaveStatus::APPROVED->value) {
            expect((float) $balance->used_days)->toBe($p['days'])
                ->and(idemRaceAuditCount($p['tenant']->id, 'leave.approved'))->toBe(1)
                ->and(idemRaceAuditCount($p['tenant']->id, 'leave.rejected'))->toBe(0);
        } else {
            expect($status)->toBe(LeaveStatus::REJECTED->value)
                ->and((float) $balance->used_days)->toBe(0.0)
                ->and(idemRaceAuditCount($p['tenant']->id, 'leave.rejected'))->toBe(1)
                ->and(idemRaceAuditCount($p['tenant']->id, 'leave.approved'))->toBe(0);
        }
    }
});

it('keeps one request and raises pending days once when identical leave requests reach the server together', function () {
    $people = [];
    // Eight people and three copies each: the window between the overlap check
    // and the insert is short, and one pair that misses it proves nothing.
    foreach (range(1, 8) as $i) {
        $f = Leave::tenant();
        $balance = Leave::balance($f['employee'], $f['type']);
        $people[] = $f + ['balance' => $balance, 'days' => Leave::days($f['employee'])];
    }

    $jobs = [];
    foreach ($people as $p) {
        $body = ['leave_type_public_id' => $p['type']->public_id, 'start_date' => Leave::START, 'end_date' => Leave::END, 'reason' => 'Family'];
        foreach ([1, 2, 3] as $attempt) {
            $jobs[] = Race::http('POST', Leave::url($p['tenant'], 'leave/request'), $p['person']->id, $body, Leave::url($p['tenant'], 'leave/my'));
        }
    }

    $results = Race::run($jobs);
    expect(Race::failures($results))->toBe([]);

    foreach ($people as $p) {
        $statuses = idemRaceStatuses($results, $p['person']->id);
        $rows = DB::table('leave_requests')->where('employee_id', $p['employee']->id)->count();
        $pending = (float) DB::table('leave_balances')->where('id', $p['balance']->id)->value('pending_days');

        expect($rows)->toBe(1, 'request rows: '.json_encode($statuses))
            ->and($pending)->toBe($p['days'])
            ->and($statuses)->toBe([201, 422, 422]);
    }
});

it('credits the month once when two accrual runs for the same tenant reach the database together', function () {
    $people = 30;
    $build = function () use ($people): array {
        $tenant = createTenant(['subdomain' => 'idem-'.strtolower(Str::random(10))]);
        $type = LeaveType::factory()->monthly()->create(['tenant_id' => $tenant->id, 'default_days' => 24]);
        $year = LeaveYear::forTenantId($tenant->id)->yearOf(Carbon::now());
        $ids = [];
        foreach (range(1, $people) as $i) {
            $employee = Employee::factory()->create(['tenant_id' => $tenant->id, 'gender' => 'male', 'hire_date' => '2020-01-01']);
            // Created up front so the only thing racing is the read-then-increment.
            LeaveBalance::query()->create([
                'tenant_id' => $tenant->id, 'employee_id' => $employee->id, 'leave_type_id' => $type->id,
                'year' => $year, 'entitled_days' => 0, 'used_days' => 0, 'carried_days' => 0, 'pending_days' => 0,
            ]);
            $ids[] = $employee->id;
        }

        return [$tenant, $type, $ids];
    };

    // A control tenant, accrued once and in one process, says what one run credits.
    [$control, $controlType] = $build();
    $controlCredited = app(LeaveBalanceService::class)->accrueMonthly($control->id);
    $expected = (float) DB::table('leave_balances')->where('tenant_id', $control->id)->sum('entitled_days');

    [$tenant, $type] = $build();
    $results = Race::run(array_fill(0, 2, ['action' => 'accrue', 'tenant_id' => $tenant->id]));
    expect(Race::failures($results))->toBe([]);

    // Each balance is credited by exactly one of the two runs, so the counts the runs
    // report add up to what one run reports, not to twice that.
    $reported = array_sum(array_map(fn (array $r) => (int) ($r['out']['accrued'] ?? 0), $results));

    $actual = (float) DB::table('leave_balances')->where('tenant_id', $tenant->id)->sum('entitled_days');
    $overCredited = DB::table('leave_balances')->where('tenant_id', $tenant->id)->where('entitled_days', '>', $expected / $people + 0.05)->count();

    expect($expected)->toBeGreaterThan(0.0);
    expect($actual)->toBe($expected, sprintf(
        'two accrual runs raced: entitled_days sums to %s over %d balances where one run credits %s (%d balances over-credited)',
        $actual, $people, $expected, $overCredited,
    ));
    expect($reported)->toBe($controlCredited, 'the two runs together reported crediting '.$reported.' balances where one run credits '.$controlCredited);
});

it('keeps one balance per person and credits it once when two accrual runs create the balances together', function () {
    $people = 30;
    $build = function () use ($people): array {
        $tenant = createTenant(['subdomain' => 'idem-'.strtolower(Str::random(10))]);
        $type = LeaveType::factory()->monthly()->create(['tenant_id' => $tenant->id, 'default_days' => 24]);
        foreach (range(1, $people) as $i) {
            Employee::factory()->create(['tenant_id' => $tenant->id, 'gender' => 'male', 'hire_date' => '2020-01-01']);
        }

        // No balance exists yet, so both runs go through firstOrCreate on the unique key.
        return [$tenant, $type];
    };

    // A control tenant, accrued once and in one process, says what one run credits.
    [$control] = $build();
    $controlCredited = app(LeaveBalanceService::class)->accrueMonthly($control->id);
    $expected = (float) DB::table('leave_balances')->where('tenant_id', $control->id)->sum('entitled_days');

    [$tenant] = $build();
    $results = Race::run(array_fill(0, 2, ['action' => 'accrue', 'tenant_id' => $tenant->id]));
    expect(Race::failures($results))->toBe([]);

    $reported = array_sum(array_map(fn (array $r) => (int) ($r['out']['accrued'] ?? 0), $results));

    $rows = DB::table('leave_balances')->where('tenant_id', $tenant->id);
    $count = (clone $rows)->count();
    $duplicates = (clone $rows)->select('employee_id', 'leave_type_id', 'year')
        ->groupBy('employee_id', 'leave_type_id', 'year')->havingRaw('count(*) > 1')->get()->count();
    $actual = (float) (clone $rows)->sum('entitled_days');

    expect($expected)->toBeGreaterThan(0.0);
    expect($count)->toBe($people, sprintf('leave_balances rows: %d where one per person is %d', $count, $people));
    expect($duplicates)->toBe(0, sprintf('%d (employee, type, year) keys appear more than once', $duplicates));
    expect($actual)->toBe($expected, sprintf('entitled_days sums to %s where one run credits %s', $actual, $expected));
    expect($reported)->toBe($controlCredited, 'the two runs together reported crediting '.$reported.' balances where one run credits '.$controlCredited);
});

it('carries the old year once when two carry-forward runs for the same tenant reach the database together', function () {
    $people = 30;
    $build = function () use ($people): array {
        $tenant = createTenant(['subdomain' => 'idem-'.strtolower(Str::random(10))]);
        $type = LeaveType::factory()->create([
            'tenant_id' => $tenant->id, 'default_days' => 20, 'carry_forward' => true, 'max_carry_days' => 5,
        ]);
        $to = LeaveYear::forTenantId($tenant->id)->yearOf(Carbon::now());
        foreach (range(1, $people) as $i) {
            $employee = Employee::factory()->create(['tenant_id' => $tenant->id, 'gender' => 'male', 'hire_date' => '2020-01-01']);
            // Twenty entitled and twelve used leave eight, which the cap of five cuts to five.
            LeaveBalance::query()->create([
                'tenant_id' => $tenant->id, 'employee_id' => $employee->id, 'leave_type_id' => $type->id,
                'year' => $to - 1, 'entitled_days' => 20, 'used_days' => 12, 'carried_days' => 0, 'pending_days' => 0,
            ]);
        }

        return [$tenant, $to - 1, $to];
    };

    [$control, $controlFrom, $controlTo] = $build();
    app(LeaveBalanceService::class)->carryForward($control->id, $controlFrom, $controlTo);
    $expected = (float) DB::table('leave_balances')->where('tenant_id', $control->id)->where('year', $controlTo)->sum('carried_days');

    [$tenant, $from, $to] = $build();
    $results = Race::run(array_fill(0, 2, ['action' => 'carry_forward', 'tenant_id' => $tenant->id, 'from_year' => $from, 'to_year' => $to]));
    expect(Race::failures($results))->toBe([]);

    $rows = DB::table('leave_balances')->where('tenant_id', $tenant->id)->where('year', $to);
    $actual = (float) (clone $rows)->sum('carried_days');
    $wrong = (clone $rows)->where('carried_days', '!=', 5.0)->count();

    expect($expected)->toBe(150.0)
        ->and((clone $rows)->count())->toBe($people, 'to-year balances: one per person, a raced firstOrCreate must not double a row')
        ->and($wrong)->toBe(0, 'to-year balances not holding 5.0 carried days')
        ->and($actual)->toBe($expected);
});

it('carries the decided days when a carry-forward run and a rejection reach the server together', function () {
    // LVR-CARRY-05: pending 5 of 16 on the last day carries 11; a rejection gives the 5
    // days back and the carry is 16. The run and the rejection take the old balance's
    // lock in the same order, so whichever lands last, the carry ends at 16.
    $pairs = [];
    foreach (range(1, 4) as $i) {
        $f = Leave::tenant();
        $f['type']->update(['carry_forward' => true, 'max_carry_days' => 16, 'is_active' => true]);
        $leaveYear = LeaveYear::forTenantId($f['tenant']->id);
        $to = $leaveYear->current();
        $start = $leaveYear->starts($to - 1)->addDays(10)->toDateString();
        $end = $leaveYear->starts($to - 1)->addDays(14)->toDateString();

        $make = fn (int $year, float $entitled, float $carried, float $pending): LeaveBalance => LeaveBalance::query()->create([
            'tenant_id' => $f['tenant']->id, 'employee_id' => $f['employee']->id, 'leave_type_id' => $f['type']->id,
            'year' => $year, 'entitled_days' => $entitled, 'used_days' => 0, 'carried_days' => $carried, 'pending_days' => $pending,
        ]);
        $make($to - 1, 16, 0, 5);
        $new = $make($to, 0, 11, 0);
        $request = Leave::request($f['employee'], $f['type'], LeaveStatus::PENDING, 5, $start, $end);

        $pairs[] = $f + ['from' => $to - 1, 'to' => $to, 'new' => $new, 'request' => $request];
    }

    $jobs = [];
    foreach ($pairs as $p) {
        $jobs[] = Race::http('PUT', Leave::url($p['tenant'], "leave/{$p['request']->public_id}/reject"), $p['hr']->id, ['reason' => 'Busy week'], Leave::url($p['tenant'], "leave/{$p['request']->public_id}"));
        $jobs[] = ['action' => 'carry_forward', 'tenant_id' => $p['tenant']->id, 'from_year' => $p['from'], 'to_year' => $p['to']];
    }

    $results = Race::run($jobs);
    expect(Race::failures($results))->toBe([]);

    foreach ($pairs as $p) {
        $status = DB::table('leave_requests')->where('id', $p['request']->id)->value('status');
        $carried = (float) DB::table('leave_balances')->where('id', $p['new']->id)->value('carried_days');
        $pending = (float) DB::table('leave_balances')->where('tenant_id', $p['tenant']->id)->where('year', $p['from'])->value('pending_days');

        expect($status)->toBe('rejected')
            ->and($pending)->toBe(0.0)
            ->and($carried)->toBe(16.0);
    }
});
