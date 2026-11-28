<?php

declare(strict_types=1);

use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Services\Payroll\BankExportService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\IdempotencyFixtures as Fx;

/*
 * What the product does today with a payroll run that holds one person twice
 * (IDEM-01, the question its race test left open). The doubled run is made by
 * copying the person's entry, as the race left it before the run row was
 * locked per batch. Nothing in the schema refuses the copy yet. This test
 * documents the behaviour and is rewritten when the unique index on
 * (payroll_run_id, employee_id) lands.
 */

it('pays a person twice when a run holds them twice, today: approval answers 200, both bank outputs list them twice and a void gives back twice', function () {
    $tenant = createTenant();
    $user = actingAsUser(['role' => UserRole::TENANT_ADMIN], $tenant);
    $employee = Fx::employeeWithBalances($tenant);
    $run = Fx::processRun($tenant, $user->id);

    $entry = (array) DB::table('payroll_entries')->where('payroll_run_id', $run->id)->first();
    unset($entry['id']);
    $entry['public_id'] = (string) Str::ulid();
    DB::table('payroll_entries')->insert($entry);

    expect(DB::table('payroll_entries')->where('payroll_run_id', $run->id)->where('employee_id', $employee->id)->count())->toBe(2);

    // Approval does not notice.
    test()->putJson(Fx::runUrl($tenant, $run, 'approve'))->assertOk()->assertJsonPath('status', 'approved');

    // Each payslip withheld a loan instalment and cost sharing, yet each
    // balance moved once: every balance is read before any is applied, so the
    // second movement starts from the same figure and writes the same result.
    expect($run->fresh()->status)->toBe('approved')
        ->and(Fx::loanRemaining($employee))->toBe(220000)
        ->and(Fx::costSharingOutstanding($employee))->toBe(4920000);

    $applied = AuditLog::where('action', 'payroll.balances_applied')->get();
    expect($applied)->toHaveCount(1)
        ->and(count($applied->first()->payload['movements'] ?? []))->toBe(4);

    // Both bank outputs pay the person twice.
    $csv = app(BankExportService::class)->generateCsv($run->fresh());
    $lines = array_values(array_filter(explode("\r\n", $csv), fn ($l) => $l !== ''));
    expect($lines)->toHaveCount(3);

    test()->getJson(Fx::runUrl($tenant, $run, 'export/bank'))
        ->assertOk()
        ->assertJsonPath('total_entries', 2)
        ->assertJsonPath('total_amount_cents', 1058000);

    // A void gives back once per entry, so twice: both balances end above
    // where they stood before the run (240000 and 5000000).
    test()->postJson(Fx::runUrl($tenant, $run, 'void'), ['reason' => 'Doubled run'])->assertOk();

    expect(Fx::loanRemaining($employee))->toBe(260000)
        ->and(Fx::costSharingOutstanding($employee))->toBe(5080000);
});
