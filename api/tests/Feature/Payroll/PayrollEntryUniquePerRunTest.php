<?php

declare(strict_types=1);

use App\Enums\UserRole;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\Support\IdempotencyFixtures as Fx;

/*
 * The database refuses a second payroll entry for one employee in one run.
 * The engine already writes each person once, under a row lock per batch;
 * this is the last line of defence behind it.
 */

it('refuses a second entry for the same employee in the same run', function () {
    $tenant = createTenant();
    $user = actingAsUser(['role' => UserRole::TENANT_ADMIN], $tenant);
    $employee = Fx::employeeWithBalances($tenant);
    $run = Fx::processRun($tenant, $user->id);

    $entry = (array) DB::table('payroll_entries')->where('payroll_run_id', $run->id)->first();
    unset($entry['id']);
    $entry['public_id'] = (string) Str::ulid();

    expect(fn () => DB::table('payroll_entries')->insert($entry))->toThrow(UniqueConstraintViolationException::class);

    expect(DB::table('payroll_entries')->where('payroll_run_id', $run->id)->where('employee_id', $employee->id)->count())->toBe(1);
});

it('allows the same employee in two different runs', function () {
    $tenant = createTenant();
    $user = actingAsUser(['role' => UserRole::TENANT_ADMIN], $tenant);
    $employee = Fx::employeeWithBalances($tenant);
    $run = Fx::processRun($tenant, $user->id);

    $second = (array) DB::table('payroll_runs')->where('id', $run->id)->first();
    unset($second['id']);
    $second['public_id'] = (string) Str::ulid();
    $second['status'] = 'draft';
    $secondId = DB::table('payroll_runs')->insertGetId($second);

    $entry = (array) DB::table('payroll_entries')->where('payroll_run_id', $run->id)->first();
    unset($entry['id']);
    $entry['public_id'] = (string) Str::ulid();
    $entry['payroll_run_id'] = $secondId;
    DB::table('payroll_entries')->insert($entry);

    expect(DB::table('payroll_entries')->where('employee_id', $employee->id)->count())->toBe(2)
        ->and(DB::table('payroll_entries')->where('payroll_run_id', $run->id)->where('employee_id', $employee->id)->count())->toBe(1)
        ->and(DB::table('payroll_entries')->where('payroll_run_id', $secondId)->where('employee_id', $employee->id)->count())->toBe(1);
});

it('holds the rule as a unique index named payroll_entries_run_employee_unique and no longer keeps the plain pay_run_emp', function () {
    $indexes = collect(Schema::getIndexes('payroll_entries'));
    $unique = $indexes->firstWhere('name', 'payroll_entries_run_employee_unique');

    expect($unique)->not->toBeNull()
        ->and($unique['unique'])->toBeTrue()
        ->and($unique['columns'])->toBe(['payroll_run_id', 'employee_id'])
        ->and($indexes->pluck('name')->all())->not->toContain('pay_run_emp');
});

it('refuses to migrate while a run already holds an employee twice, names the pair and changes nothing', function () {
    if (DB::connection()->getDriverName() !== 'sqlite') {
        test()->markTestSkipped('Dropping an index is DDL and commits implicitly on MariaDB, which breaks the suite transaction.');
    }

    $tenant = createTenant();
    $user = actingAsUser(['role' => UserRole::TENANT_ADMIN], $tenant);
    Fx::employeeWithBalances($tenant);
    $run = Fx::processRun($tenant, $user->id);

    $migration = require base_path('database/migrations/2026_11_29_000001_make_payroll_entries_unique_per_run_and_employee.php');
    $migration->down();

    $entry = (array) DB::table('payroll_entries')->where('payroll_run_id', $run->id)->first();
    $employeePublicId = DB::table('employees')->where('id', $entry['employee_id'])->value('public_id');
    unset($entry['id']);
    $entry['public_id'] = (string) Str::ulid();
    DB::table('payroll_entries')->insert($entry);

    $message = null;
    try {
        $migration->up();
    } catch (RuntimeException $e) {
        $message = $e->getMessage();
    }

    expect($message)->not->toBeNull()
        ->and($message)->toContain($run->public_id)
        ->and($message)->toContain($employeePublicId)
        ->and($message)->toContain('2 entries')
        ->and($message)->toContain('nothing was changed');

    $names = collect(Schema::getIndexes('payroll_entries'))->pluck('name')->all();
    expect($names)->not->toContain('payroll_entries_run_employee_unique')
        ->and($names)->toContain('pay_run_emp')
        ->and(DB::table('payroll_entries')->where('payroll_run_id', $run->id)->count())->toBe(2);
});
