<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Which completed year earns a leave type's first seniority step (LVR-ENT-03,
 * ruled 2026-12-01).
 *
 * Proclamation 1156/2019 Art. 77(1) reads 16 working days for the first year of
 * service plus one for every additional two years: 16, 16, 17, 17, 18 for 1 to
 * 5 completed years (Reading B, offset 1). The engine gave the first extra day
 * after 2 completed years: 16, 17, 17, 18, 18 (Reading A, offset 0), which is
 * more than the law. The reading is stored per type:
 * `default + intdiv(max(0, years - offset), every) x extra`.
 *
 * `seniority_first_step_after_years` is the reading shown on the form: the one in
 * force, or the one that applies from the next leave year once a move is pending.
 * A change HR makes applies from the next leave year, and a year already paid keeps
 * the reading it was paid on however many moves follow, so
 * `seniority_first_step_history` (JSON, null until the first move) lists
 * `{from_year, value}` entries in ascending order; the first, at `from_year` 0, is
 * the reading the type began with. The reading for a leave year is the value of the
 * latest entry whose `from_year` is not after it.
 *
 * Every type that exists gets 0, the organisation's own more generous policy:
 * it pays exactly what it paid yesterday. The new column names no application
 * class, so the migration runs the same whatever columns come after it. No `after()`:
 * the columns are appended, so the change stays instant on MariaDB.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('leave_types', function (Blueprint $table) {
            $table->unsignedTinyInteger('seniority_first_step_after_years')->default(0);
            $table->json('seniority_first_step_history')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('leave_types', function (Blueprint $table) {
            $table->dropColumn(['seniority_first_step_after_years', 'seniority_first_step_history']);
        });
    }
};
