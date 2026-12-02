<?php

declare(strict_types=1);

use App\Enums\UserRole;
use App\Exceptions\PayrollRunRefused;
use App\Jobs\ProcessPayrollJob;
use App\Models\Employee;
use App\Models\PayrollEntry;
use App\Models\PayrollRun;
use App\Models\Tenant;
use App\Services\Payroll\PayrollEngine;
use App\Services\Payroll\StatutoryRules;
use Carbon\Carbon;

/*
 * PYR-PAG-06, ruled by the owner through the development session on
 * 2026-12-01; no accountant has signed. Under full_month a period whose every
 * day is Pagume is refused: Pagume is paid within the Nehase or Meskerem
 * period. Under daily_rate it is allowed (PYR-PAG-03). A period that holds
 * Pagume and other days is never refused.
 */

function pagumeStrategy(Tenant $tenant, string $strategy): void
{
    $tenant->update(['settings' => [...(array) $tenant->settings, 'pagumen_proration_strategy' => $strategy]]);
    app(StatutoryRules::class)->forget();
}

function pagumeUrl(Tenant $tenant, string $path): string
{
    return "http://{$tenant->subdomain}.ethr.test/api/v1/payroll/{$path}";
}

it('refuses to preview and to process a Pagume-only period under full_month', function () {
    $tenant = createTenant();
    actingAsUser(['role' => UserRole::FINANCE_ADMIN], $tenant);
    pagumeStrategy($tenant, 'full_month');
    Employee::factory()->create(['tenant_id' => $tenant->id, 'salary_cents' => 600_000, 'hire_date' => '2025-01-01']);
    $body = ['period_start' => '2026-09-06', 'period_end' => '2026-09-10'];

    test()->postJson(pagumeUrl($tenant, 'preview'), $body)
        ->assertStatus(422)
        ->assertJsonPath('type', 'https://ethr.et/errors/pagume-only-period');

    test()->postJson(pagumeUrl($tenant, 'process'), $body + ['idempotency_key' => 'pagume-only'])
        ->assertStatus(422)
        ->assertJsonPath('type', 'https://ethr.et/errors/pagume-only-period')
        ->assertJsonPath('title', 'Pagume is not a pay period');

    expect(PayrollRun::query()->where('tenant_id', $tenant->id)->count())->toBe(0)
        ->and(PayrollEntry::query()->where('tenant_id', $tenant->id)->count())->toBe(0);
});

it('refuses the same period when the engine is called directly', function () {
    $tenant = createTenant();
    $user = actingAsUser(['role' => UserRole::FINANCE_ADMIN], $tenant);
    pagumeStrategy($tenant, 'full_month');
    Employee::factory()->create(['tenant_id' => $tenant->id, 'salary_cents' => 600_000, 'hire_date' => '2025-01-01']);

    expect(fn () => app(PayrollEngine::class)->process($tenant->id, Carbon::parse('2026-09-06'), Carbon::parse('2026-09-10'), $user->id))
        ->toThrow(PayrollRunRefused::class);

    expect(PayrollRun::query()->where('tenant_id', $tenant->id)->count())->toBe(0);
});

it('refuses a six-day Pagume of a leap year and a period of one Pagume day', function () {
    $tenant = createTenant();
    $user = actingAsUser(['role' => UserRole::FINANCE_ADMIN], $tenant);
    pagumeStrategy($tenant, 'full_month');
    $engine = app(PayrollEngine::class);

    foreach ([['2027-09-06', '2027-09-11'], ['2026-09-08', '2026-09-08']] as [$start, $end]) {
        expect(fn () => $engine->process($tenant->id, Carbon::parse($start), Carbon::parse($end), $user->id))
            ->toThrow(PayrollRunRefused::class);
    }
});

it('refuses to reprocess a voided Pagume-only run when the strategy is now full_month', function () {
    $tenant = createTenant();
    $user = actingAsUser(['role' => UserRole::FINANCE_ADMIN], $tenant);
    pagumeStrategy($tenant, 'full_month');
    $voided = PayrollRun::factory()->create([
        'tenant_id' => $tenant->id,
        'period_start' => '2026-09-06',
        'period_end' => '2026-09-10',
        'period_label' => 'Pagume 2018',
        'status' => 'voided',
    ]);

    expect(fn () => app(PayrollEngine::class)->reprocess($voided, $user->id, 'again'))
        ->toThrow(PayrollRunRefused::class);

    expect(PayrollRun::query()->where('tenant_id', $tenant->id)->count())->toBe(1);
});

it('allows the same period under daily_rate', function () {
    $tenant = createTenant();
    $user = actingAsUser(['role' => UserRole::FINANCE_ADMIN], $tenant);
    pagumeStrategy($tenant, 'daily_rate');
    Employee::factory()->create(['tenant_id' => $tenant->id, 'salary_cents' => 600_000, 'hire_date' => '2025-01-01']);

    test()->postJson(pagumeUrl($tenant, 'preview'), ['period_start' => '2026-09-06', 'period_end' => '2026-09-10'])
        ->assertOk()
        ->assertJsonCount(1, 'payslips');

    $run = app(PayrollEngine::class)->process($tenant->id, Carbon::parse('2026-09-06'), Carbon::parse('2026-09-10'), $user->id)->run;

    expect($run->status)->toBe('completed')
        ->and((int) PayrollEntry::query()->where('payroll_run_id', $run->id)->value('basic_salary_cents'))->toBe(98_630);
});

it('allows a period that holds Pagume and other days under full_month', function () {
    $tenant = createTenant();
    $user = actingAsUser(['role' => UserRole::FINANCE_ADMIN], $tenant);
    pagumeStrategy($tenant, 'full_month');
    Employee::factory()->create(['tenant_id' => $tenant->id, 'salary_cents' => 600_000, 'hire_date' => '2025-01-01']);

    $run = app(PayrollEngine::class)->process($tenant->id, Carbon::parse('2026-09-06'), Carbon::parse('2026-09-12'), $user->id)->run;

    expect($run->status)->toBe('completed')
        ->and((int) PayrollEntry::query()->where('payroll_run_id', $run->id)->value('basic_salary_cents'))->toBe(600_000);
});

it('does not refuse a pay-difference replay of a stored Pagume-only entry', function () {
    $tenant = createTenant();
    $user = actingAsUser(['role' => UserRole::FINANCE_ADMIN], $tenant);
    pagumeStrategy($tenant, 'daily_rate');
    Employee::factory()->create(['tenant_id' => $tenant->id, 'salary_cents' => 600_000, 'hire_date' => '2025-01-01']);
    $engine = app(PayrollEngine::class);
    $run = $engine->process($tenant->id, Carbon::parse('2026-09-06'), Carbon::parse('2026-09-10'), $user->id)->run;
    $entry = PayrollEntry::query()->where('payroll_run_id', $run->id)->sole();

    pagumeStrategy($tenant, 'full_month');

    $result = $engine->counterfactual($entry->fresh());

    expect($result['paid']['gross_cents'])->toBeInt()
        ->and($result['due']['gross_cents'])->toBeInt();
});

it('fails the run with the same message when the strategy changes between the reservation and the job', function () {
    $tenant = createTenant();
    $user = actingAsUser(['role' => UserRole::FINANCE_ADMIN], $tenant);
    pagumeStrategy($tenant, 'daily_rate');
    Employee::factory()->create(['tenant_id' => $tenant->id, 'salary_cents' => 600_000, 'hire_date' => '2025-01-01']);
    $engine = app(PayrollEngine::class);
    $run = $engine->reserve($tenant->id, Carbon::parse('2026-09-06'), Carbon::parse('2026-09-10'), $user->id, 'race')->run;

    pagumeStrategy($tenant, 'full_month');

    $job = new ProcessPayrollJob($run->id, $tenant->id);
    $caught = null;
    try {
        $job->handle($engine);
    } catch (PayrollRunRefused $e) {
        $caught = $e;
        $job->failed($e);
    }

    expect($caught)->not->toBeNull()
        ->and($caught->type)->toBe('https://ethr.et/errors/pagume-only-period')
        ->and($caught->getMessage())->toContain('2026-09-06')
        ->and($run->fresh()->status)->toBe('failed')
        ->and(PayrollEntry::query()->where('payroll_run_id', $run->id)->count())->toBe(0);
});
