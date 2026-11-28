<?php

declare(strict_types=1);

use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Services\Payroll\BankExportService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\IdempotencyFixtures as Fx;

/*
 * A payroll run cannot hold one person twice: the database refuses it.
 *
 * History, measured before 2026_11_29_000001_make_payroll_entries_unique_per_run_and_employee
 * added the unique index, with one entry copied into the same run by a raw insert:
 *   - approve answered 200 and the run was approved;
 *   - loan remaining went to 220000 and cost sharing outstanding to 4920000 (moved
 *     once), while the single payroll.balances_applied audit row listed 4 movements,
 *     two per balance, each from the same starting balance;
 *   - the bank CSV had 2 data lines for the person, and export/bank answered
 *     total_entries 2 and total_amount_cents 1058000, twice one net of 529000;
 *   - void answered 200 and left loan remaining at 260000 and cost sharing at
 *     5080000, given back twice.
 * Now the copy is refused, and the run behaves as a run of one entry per person.
 */

it('refuses to hold a person twice in one run, so approval moves the balances once, both bank outputs list them once and a void gives back once', function () {
    $tenant = createTenant();
    $user = actingAsUser(['role' => UserRole::TENANT_ADMIN], $tenant);
    $employee = Fx::employeeWithBalances($tenant);
    $run = Fx::processRun($tenant, $user->id);

    $entry = (array) DB::table('payroll_entries')->where('payroll_run_id', $run->id)->first();
    unset($entry['id']);
    $entry['public_id'] = (string) Str::ulid();

    expect(fn () => DB::table('payroll_entries')->insert($entry))->toThrow(UniqueConstraintViolationException::class);
    expect(DB::table('payroll_entries')->where('payroll_run_id', $run->id)->where('employee_id', $employee->id)->count())->toBe(1);

    test()->putJson(Fx::runUrl($tenant, $run, 'approve'))->assertOk()->assertJsonPath('status', 'approved');

    expect($run->fresh()->status)->toBe('approved')
        ->and(Fx::loanRemaining($employee))->toBe(220000)
        ->and(Fx::costSharingOutstanding($employee))->toBe(4920000);

    $applied = AuditLog::where('action', 'payroll.balances_applied')->get();
    expect($applied)->toHaveCount(1)
        ->and(count($applied->first()->payload['movements'] ?? []))->toBe(2);

    $csv = app(BankExportService::class)->generateCsv($run->fresh());
    $lines = array_values(array_filter(explode("\r\n", $csv), fn ($l) => $l !== ''));
    expect($lines)->toHaveCount(2);

    test()->getJson(Fx::runUrl($tenant, $run, 'export/bank'))
        ->assertOk()
        ->assertJsonPath('total_entries', 1)
        ->assertJsonPath('total_amount_cents', 529000);

    test()->postJson(Fx::runUrl($tenant, $run, 'void'), ['reason' => 'Doubled run'])->assertOk();

    expect(Fx::loanRemaining($employee))->toBe(240000)
        ->and(Fx::costSharingOutstanding($employee))->toBe(5000000);
});
