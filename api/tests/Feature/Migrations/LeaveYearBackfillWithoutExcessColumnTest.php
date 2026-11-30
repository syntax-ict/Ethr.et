<?php

declare(strict_types=1);

use App\Models\Employee;
use App\Models\LeaveBalance;
use App\Models\LeaveType;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * The 2026-11-02 migration that gives every organisation a leave year ran long before
 * `leave_balances.imported_excess_days` existed. On a database that is still before it
 * (a restored old backup, an on-prem upgrade), it must not read that column, or every
 * later migration is blocked.
 */
it('gives an organisation a leave year on a database that has no imported_excess_days column yet', function () {
    $recorded = createTenant();
    $empty = createTenant();
    $chose = createTenant();
    $person = Employee::factory()->create(['tenant_id' => $recorded->id]);
    LeaveBalance::query()->create([
        'tenant_id' => $recorded->id, 'employee_id' => $person->id,
        'leave_type_id' => LeaveType::factory()->create(['tenant_id' => $recorded->id])->id,
        'year' => 2026, 'entitled_days' => 16, 'used_days' => 0, 'carried_days' => 2, 'pending_days' => 0,
    ]);
    DB::table('tenants')->whereIn('id', [$recorded->id, $empty->id])->update(['settings' => json_encode(['calendar' => 'gregorian'])]);
    DB::table('tenants')->where('id', $chose->id)->update(['settings' => json_encode(['leave_year' => 'gregorian'])]);

    Schema::table('leave_balances', fn (Blueprint $t) => $t->dropColumn('imported_excess_days'));

    // SQLite reads an unknown double-quoted name as a string, so it would not refuse the column; MariaDB does.
    // The queries the migration runs are the proof that it no longer names it.
    $sql = [];
    DB::listen(function ($query) use (&$sql): void {
        if (str_starts_with(strtolower($query->sql), 'select')) {
            $sql[] = $query->sql;
        }
    });

    try {
        $migration = require database_path('migrations/2026_11_02_000001_give_every_organisation_a_leave_year.php');
        $migration->up();
    } finally {
        Schema::table('leave_balances', fn (Blueprint $t) => $t->decimal('imported_excess_days', 5, 1)->default(0));
    }

    $year = fn ($tenant): ?string => json_decode((string) DB::table('tenants')->where('id', $tenant->id)->value('settings'), true)['leave_year'] ?? null;

    expect(array_filter($sql, fn (string $q): bool => str_contains($q, 'imported_excess_days')))->toBe([])
        ->and($year($recorded))->toBe('gregorian')
        ->and($year($empty))->toBe('ethiopian')
        ->and($year($chose))->toBe('gregorian');
});
