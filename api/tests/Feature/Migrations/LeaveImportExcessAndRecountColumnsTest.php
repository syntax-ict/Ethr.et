<?php

declare(strict_types=1);

use App\Models\Employee;
use App\Models\Holiday;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Three columns ship ahead of the code that uses them. These tests pin the
 * schema: the columns exist with their defaults, and the migration undoes and
 * repeats cleanly. Rows are written with the query builder, because no model
 * knows the new columns yet.
 */
function excessColumnsMigration(): object
{
    return require database_path('migrations/2026_11_30_000001_add_columns_for_the_leave_import_excess_and_the_holiday_recount.php');
}

function excessColumnsBalance(float $entitled, ?float $excess = null): int
{
    $tenant = createTenant();
    $employee = Employee::factory()->create(['tenant_id' => $tenant->id]);
    $type = LeaveType::factory()->create(['tenant_id' => $tenant->id]);

    $row = [
        'tenant_id' => $tenant->id,
        'employee_id' => $employee->id,
        'leave_type_id' => $type->id,
        'year' => 2026,
        'entitled_days' => $entitled,
        'created_at' => now(),
        'updated_at' => now(),
    ];
    if ($excess !== null) {
        $row['imported_excess_days'] = $excess;
    }

    return DB::table('leave_balances')->insertGetId($row);
}

it('adds the three columns with their defaults', function () {
    // Fails if a column is missing, if imported_excess_days does not default to 0,
    // or if either nullable column gets a default other than NULL.
    expect(Schema::hasColumn('leave_balances', 'imported_excess_days'))->toBeTrue()
        ->and(Schema::hasColumn('holidays', 'source'))->toBeTrue()
        ->and(Schema::hasColumn('leave_requests', 'days_counted_at'))->toBeTrue();

    $id = excessColumnsBalance(5.0);
    expect((float) DB::table('leave_balances')->where('id', $id)->value('imported_excess_days'))->toBe(0.0);

    $holiday = Holiday::factory()->create();
    expect(DB::table('holidays')->where('id', $holiday->id)->value('source'))->toBeNull();

    $tenant = createTenant();
    $request = LeaveRequest::factory()->create([
        'tenant_id' => $tenant->id,
        'employee_id' => Employee::factory()->create(['tenant_id' => $tenant->id])->id,
        'leave_type_id' => LeaveType::factory()->create(['tenant_id' => $tenant->id])->id,
    ]);
    expect(DB::table('leave_requests')->where('id', $request->id)->value('days_counted_at'))->toBeNull();
});

it('folds the excess back into entitled on down, leaves other balances alone, and up restores the column at 0', function () {
    // Fails if down() drops the column without adding the excess to entitled (it would stay 4.0),
    // if it changes a balance that has no excess, or if up() does not bring the column back at 0.
    $withExcess = excessColumnsBalance(4.0, 6.0);
    $without = excessColumnsBalance(3.0);

    excessColumnsMigration()->down();

    expect(Schema::hasColumn('leave_balances', 'imported_excess_days'))->toBeFalse()
        ->and(Schema::hasColumn('holidays', 'source'))->toBeFalse()
        ->and(Schema::hasColumn('leave_requests', 'days_counted_at'))->toBeFalse()
        ->and((float) DB::table('leave_balances')->where('id', $withExcess)->value('entitled_days'))->toBe(10.0)
        ->and((float) DB::table('leave_balances')->where('id', $without)->value('entitled_days'))->toBe(3.0);

    excessColumnsMigration()->up();

    expect(Schema::hasColumn('leave_balances', 'imported_excess_days'))->toBeTrue()
        ->and((float) DB::table('leave_balances')->where('id', $withExcess)->value('imported_excess_days'))->toBe(0.0);
});

it('is harmless to run up twice, and down twice', function () {
    // Fails if a step lacks its hasColumn guard: the second run would add or drop a column already added or dropped,
    // or if a second up() resets a stored excess.
    $id = excessColumnsBalance(2.0, 1.0);

    excessColumnsMigration()->up();
    excessColumnsMigration()->up();

    expect((float) DB::table('leave_balances')->where('id', $id)->value('imported_excess_days'))->toBe(1.0);

    excessColumnsMigration()->down();
    excessColumnsMigration()->down();

    expect((float) DB::table('leave_balances')->where('id', $id)->value('entitled_days'))->toBe(3.0);

    excessColumnsMigration()->up();
});
