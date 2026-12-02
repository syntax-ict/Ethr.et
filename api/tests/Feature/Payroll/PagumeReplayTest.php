<?php

declare(strict_types=1);

use App\Enums\UserRole;
use App\Models\Employee;
use App\Models\PayrollEntry;
use App\Models\PayrollPayDifference;
use App\Models\PayrollRule;
use App\Models\PayrollRun;
use App\Models\User;
use App\Services\Payroll\PayDifferenceRecorder;
use App\Services\Payroll\PayrollEngine;
use App\Services\Payroll\SalaryHistoryWriter;
use App\Services\Payroll\StatutoryRules;
use App\Services\PersonnelActionService;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;

/*
 * PYR-ALW-07 and the replay of a stored entry (ruled by the owner through the
 * development session on 2026-12-01; no accountant has signed): an entry is
 * replayed with the fixed-allowance rule of its own calculation log version. Below
 * 1.13 a fixed allowance is paid without the Pagume step on both sides of a pay
 * difference, so the paid side equals the stored payslip and the difference
 * isolates what changed.
 */

/**
 * A daily_rate Pagume entry, basic 600,000 and a fixed non-taxable transport of 60,000,
 * stored as the given log version left it.
 *
 * @return array{0: Employee, 1: PayrollEntry}
 */
function pagumeStoredEntry(?string $version): array
{
    $tenant = createTenant();
    $tenant->update(['settings' => ['pagumen_proration_strategy' => 'daily_rate']]);
    app(StatutoryRules::class)->forget();
    $user = actingAsUser(['role' => UserRole::FINANCE_ADMIN], $tenant);
    $employee = Employee::factory()->create(['tenant_id' => $tenant->id, 'salary_cents' => 600_000, 'hire_date' => '2025-01-01']);
    PayrollRule::factory()->fixed(60_000)->create(['tenant_id' => $tenant->id, 'name' => 'Transport', 'is_taxable' => false]);

    $run = app(PayrollEngine::class)->process($tenant->id, Carbon::parse('2026-09-06'), Carbon::parse('2026-09-10'), $user->id)->run;
    $entry = PayrollEntry::query()->where('payroll_run_id', $run->id)->sole();

    if ($version !== '1.13') {
        // The entry as 1.12 (or an entry with no version) stored it: transport paid in full.
        $log = $entry->calculation_log;
        if ($version === null) {
            unset($log['version']);
        } else {
            $log['version'] = $version;
        }
        foreach ($log['steps'] as $i => $step) {
            if (($step['step'] ?? null) === 'allowances') {
                unset($log['steps'][$i]['pagume_days'], $log['steps'][$i]['fixed_follow_pagume']);
            }
        }
        $gross = 98_630 + 60_000;
        DB::table('payroll_entries')->where('id', $entry->id)->update([
            'calculation_log' => json_encode($log),
            'gross_cents' => $gross,
        ]);
    }

    return [$employee, $entry->fresh()];
}

it('replays an entry calculated before 1.13 without the Pagume step, so nothing changed means no difference', function () {
    [, $entry] = pagumeStoredEntry('1.12');

    $result = app(PayrollEngine::class)->counterfactual($entry);

    expect($result['paid']['gross_cents'])->toBe(158_630)
        ->and($result['due']['gross_cents'])->toBe(158_630)
        ->and($result['paid']['basic_cents'])->toBe(98_630)
        ->and($result['due']['basic_cents'])->toBe(98_630)
        ->and($result['due']['net_cents'])->toBe($result['paid']['net_cents']);
});

it('treats an entry with no readable version as below 1.13', function () {
    [, $entry] = pagumeStoredEntry(null);

    $result = app(PayrollEngine::class)->counterfactual($entry);

    expect($result['paid']['gross_cents'])->toBe(158_630)
        ->and($result['due']['gross_cents'])->toBe(158_630);
});

it('isolates a back-dated salary on basic and what follows it, with transport the same on both sides', function () {
    [$employee, $entry] = pagumeStoredEntry('1.12');
    $employee->update(['salary_cents' => 700_000]);
    app(SalaryHistoryWriter::class)->record($employee->fresh(), 700_000, '2026-09-06', 'edit', null, null);

    $result = app(PayrollEngine::class)->counterfactual($entry);

    expect($result['paid']['basic_cents'])->toBe(98_630)
        ->and($result['due']['basic_cents'])->toBe(115_068)
        ->and($result['due']['basic_cents'] - $result['paid']['basic_cents'])->toBe(16_438)
        ->and($result['paid']['gross_cents'])->toBe(158_630)
        ->and($result['due']['gross_cents'])->toBe(175_068);
});

it('replays an entry at 1.13 with the Pagume step on both sides', function () {
    [, $entry] = pagumeStoredEntry('1.13');

    expect($entry->gross_cents)->toBe(108_493);

    $result = app(PayrollEngine::class)->counterfactual($entry);

    expect($result['paid']['gross_cents'])->toBe(108_493)
        ->and($result['due']['gross_cents'])->toBe(108_493);
});

it('uses the Pagume step for a new calculation whatever the version of an old entry', function () {
    [$employee] = pagumeStoredEntry('1.12');
    $tenantId = $employee->tenant_id;

    $preview = app(PayrollEngine::class)->preview($tenantId, Carbon::parse('2026-09-06'), Carbon::parse('2026-09-10'));

    expect($preview['entries'][0]['attributes']['gross_cents'])->toBe(108_493);
});

it('records a pay difference on basic alone for a 1.12 Pagume entry, with the paid side equal to the stored payslip', function () {
    [$employee, $entry] = pagumeStoredEntry('1.12');
    $user = User::query()->where('tenant_id', $employee->tenant_id)->firstOrFail();
    Queue::fake();
    $run = PayrollRun::query()->findOrFail($entry->payroll_run_id);
    app(PayrollEngine::class)->approve($run, $user->id);

    app(PersonnelActionService::class)->record($employee->fresh(), [
        'type' => 'promotion',
        'effective_date' => '2026-09-06',
        'new_salary_cents' => 700_000,
    ], $user->id);
    app(PayDifferenceRecorder::class)->computePending($employee->tenant_id);

    $row = PayrollPayDifference::query()->where('employee_id', $employee->id)->whereIn('status', ['open', 'failed', 'pending'])->sole();

    expect($row->status)->toBe('open')
        ->and($row->paid_gross_cents)->toBe(158_630)
        ->and($row->gross_cents)->toBe(16_438);
});
