<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A shift's optional second work segment: `split_out_time` is where the
     * first segment ends and `split_in_time` where the second begins. Both
     * null is a plain shift, exactly as before.
     *
     * No data is written: every existing shift reads null. The plan is
     * docs/audit/SPLIT-SHIFT-PLAN-2026-11-30.md.
     */
    public function up(): void
    {
        Schema::table('shifts', function (Blueprint $table): void {
            $table->time('split_out_time')->nullable()->after('end_time');
            $table->time('split_in_time')->nullable()->after('split_out_time');
        });
    }

    public function down(): void
    {
        Schema::table('shifts', function (Blueprint $table): void {
            $table->dropColumn(['split_out_time', 'split_in_time']);
        });
    }
};
