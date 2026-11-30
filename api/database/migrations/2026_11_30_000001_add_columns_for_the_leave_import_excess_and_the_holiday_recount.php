<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Three columns that nothing reads or writes yet.
     *
     * They ship alone, ahead of the code that uses them, so that "Deploy, then
     * migrate" has no window in which code reads a column its migration has not
     * created. The code follows in later releases.
     *
     * `leave_balances.imported_excess_days`: days imported above the monthly
     * accrual target, kept for the person as their own figure so that the
     * year-end carry, which assigns `carried_days`, cannot overwrite them
     * (leave rule LVR-ACC-10, Reading B, ruled by the owner on 2026-11-30).
     * Every existing row reads 0, which is how it was written.
     *
     * `holidays.source`: which process created the row, `auto_detect` or
     * `roll_forward`. NULL for a row made by hand in the UI and for every row
     * that exists before this release (LVR-DAYS-10, ruled 2026-11-30).
     *
     * `leave_requests.days_counted_at`: when the request's `days` was last
     * counted; read as `created_at` when NULL.
     *
     * Columns are appended, never placed with after(), so the change stays
     * instant on MariaDB. Each step checks what already exists, so a run that
     * stopped part way finishes when it is run again.
     */
    public function up(): void
    {
        if (! Schema::hasColumn('leave_balances', 'imported_excess_days')) {
            Schema::table('leave_balances', fn (Blueprint $t) => $t->decimal('imported_excess_days', 5, 1)->default(0));
        }

        if (! Schema::hasColumn('holidays', 'source')) {
            Schema::table('holidays', fn (Blueprint $t) => $t->string('source', 20)->nullable());
        }

        if (! Schema::hasColumn('leave_requests', 'days_counted_at')) {
            Schema::table('leave_requests', fn (Blueprint $t) => $t->timestamp('days_counted_at')->nullable());
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('leave_balances', 'imported_excess_days')) {
            // Raw query builder, no tenant scope: a migration runs across every tenant, on purpose.
            DB::table('leave_balances')
                ->where('imported_excess_days', '>', 0)
                ->update(['entitled_days' => DB::raw('entitled_days + imported_excess_days')]);

            Schema::table('leave_balances', fn (Blueprint $t) => $t->dropColumn('imported_excess_days'));
        }

        if (Schema::hasColumn('holidays', 'source')) {
            Schema::table('holidays', fn (Blueprint $t) => $t->dropColumn('source'));
        }

        if (Schema::hasColumn('leave_requests', 'days_counted_at')) {
            Schema::table('leave_requests', fn (Blueprint $t) => $t->dropColumn('days_counted_at'));
        }
    }
};
