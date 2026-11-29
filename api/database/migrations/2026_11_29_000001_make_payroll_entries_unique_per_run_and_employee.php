<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * One payroll entry per employee per run, held by the database.
     *
     * The engine writes each person once, under a row lock per batch. A race
     * that once wrote every employee twice into one run is fixed there. This
     * index is the last line of defence behind that fix: a second insert for
     * the same (run, employee) now fails instead of paying a person twice,
     * moving their loan and cost sharing balances twice and listing them twice
     * in both bank outputs.
     *
     * **The order of the two statements matters.** On MariaDB the foreign key
     * on `payroll_run_id` needs an index that leads with that column, and the
     * plain `pay_run_emp` is the only one. Dropping it first would be refused,
     * so the unique index is added first and the plain one is dropped second,
     * each as its own ALTER. The unique index replaces it: it leads with the
     * same column and is the same size. A run that stops between the two
     * statements finishes when it is run again, because each step checks what
     * already exists.
     *
     * The guard below is read-only and runs before anything is changed. It
     * never deletes or updates a row: entries are never deleted by a migration.
     */
    public function up(): void
    {
        $this->refuseExistingDuplicates();

        if (! Schema::hasIndex('payroll_entries', 'payroll_entries_run_employee_unique')) {
            Schema::table('payroll_entries', fn (Blueprint $t) => $t->unique(['payroll_run_id', 'employee_id'], 'payroll_entries_run_employee_unique'));
        }

        if (Schema::hasIndex('payroll_entries', 'pay_run_emp')) {
            Schema::table('payroll_entries', fn (Blueprint $t) => $t->dropIndex('pay_run_emp'));
        }
    }

    public function down(): void
    {
        if (! Schema::hasIndex('payroll_entries', 'pay_run_emp')) {
            Schema::table('payroll_entries', fn (Blueprint $t) => $t->index(['payroll_run_id', 'employee_id'], 'pay_run_emp'));
        }

        if (Schema::hasIndex('payroll_entries', 'payroll_entries_run_employee_unique')) {
            Schema::table('payroll_entries', fn (Blueprint $t) => $t->dropUnique('payroll_entries_run_employee_unique'));
        }
    }

    private function refuseExistingDuplicates(): void
    {
        // Raw query builder, no tenant scope: a migration reads every tenant, on purpose.
        $pairs = DB::table('payroll_entries')
            ->join('payroll_runs', 'payroll_runs.id', '=', 'payroll_entries.payroll_run_id')
            ->join('employees', 'employees.id', '=', 'payroll_entries.employee_id')
            ->groupBy(
                'payroll_entries.payroll_run_id',
                'payroll_entries.employee_id',
                'payroll_runs.public_id',
                'payroll_runs.status',
                'payroll_runs.tenant_id',
                'employees.public_id',
            )
            ->havingRaw('COUNT(*) > 1')
            ->orderBy('payroll_runs.tenant_id')
            ->orderBy('payroll_entries.payroll_run_id')
            ->orderBy('payroll_entries.employee_id')
            ->get([
                'payroll_runs.tenant_id as tenant_id',
                'payroll_runs.public_id as run_public_id',
                'payroll_runs.status as run_status',
                'employees.public_id as employee_public_id',
                DB::raw('COUNT(*) as entry_count'),
            ]);

        if ($pairs->isEmpty()) {
            return;
        }

        $listed = $pairs->take(20)
            ->map(fn ($row) => sprintf(
                '  tenant %s, run %s (%s), employee %s, %d entries',
                $row->tenant_id ?? 'none',
                $row->run_public_id,
                $row->run_status,
                $row->employee_public_id,
                $row->entry_count,
            ))
            ->implode("\n");

        $more = $pairs->count() > 20 ? sprintf("\n  and %d more", $pairs->count() - 20) : '';

        throw new RuntimeException(sprintf(
            "Cannot make payroll_entries unique per run and employee: %d (run, employee) pair(s) hold more than one entry.\n\n%s%s\n\n"
            .'The migration stopped first, so nothing was changed. Entries are never deleted by a migration. A doubled run in status completed '
            .'is voided and processed again. A doubled run that is approved, paid or voided needs the owner\'s decision '
            .'before anything is done to it, then migrate again.',
            $pairs->count(),
            $listed,
            $more,
        ));
    }
};
