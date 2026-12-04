<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Who opened a notice and who acknowledged it (announcement engagement PR 1),
 * and the two switches the notice itself carries: whether it asks for an
 * acknowledgement, and whether people may react to it (PR 2 reads the second;
 * the column and the nullable `reaction` are created here so the owner runs
 * `migrate` once).
 *
 * One row per person per notice, because reading, acknowledging and reacting
 * are facts about the same pair, and one unique key makes every write
 * idempotent. Every index is named: MariaDB refuses an identifier over 64
 * characters, and the generated name of the unique key would be one.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('announcements', 'requires_acknowledgement')) {
            Schema::table('announcements', function (Blueprint $table): void {
                $table->boolean('requires_acknowledgement')->default(false);
                $table->boolean('allow_reactions')->default(true);
            });
        }

        if (! Schema::hasTable('announcement_reads')) {
            Schema::create('announcement_reads', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
                $table->foreignId('announcement_id')->constrained()->cascadeOnDelete();
                $table->foreignId('user_id')->constrained()->cascadeOnDelete();
                $table->timestamp('read_at')->useCurrent();
                $table->timestamp('acknowledged_at')->nullable();
                $table->string('reaction', 20)->nullable();
                $table->timestamps();

                $table->unique(['announcement_id', 'user_id'], 'announcement_reads_notice_user_unique');
                $table->index(['tenant_id', 'announcement_id', 'acknowledged_at'], 'announcement_reads_reach_index');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('announcement_reads');

        if (Schema::hasColumn('announcements', 'requires_acknowledgement')) {
            Schema::table('announcements', function (Blueprint $table): void {
                $table->dropColumn(['requires_acknowledgement', 'allow_reactions']);
            });
        }
    }
};
