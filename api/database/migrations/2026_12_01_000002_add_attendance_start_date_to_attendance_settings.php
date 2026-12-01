<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * AR-ABS-11: the day HR says attendance began. No workday before it is read as
 * absent. Empty means the date of the organisation's first record that is not
 * voided and holds a punch (App\Services\Attendance\AbsenceWindow).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('attendance_settings', function (Blueprint $table): void {
            $table->date('attendance_start_date')->nullable()->after('reconciliation_mode');
        });
    }

    public function down(): void
    {
        Schema::table('attendance_settings', function (Blueprint $table): void {
            $table->dropColumn('attendance_start_date');
        });
    }
};
