<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The leave year became an organisation setting on 2026-11-02 (#521), with
 * Gregorian for any organisation that had not chosen. The Ethiopian year is
 * now the default for everyone, so this writes the setting into every
 * organisation that has none: the Ethiopian year, or the Gregorian year it
 * already runs on when leave is recorded under those year numbers
 * (the query below, frozen as it was when this migration was written, so that
 * it reads no column a later migration creates). Writing it explicitly is what
 * keeps the second group where it is once the default changes.
 *
 * A setting an organisation already chose is never touched.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('tenants')
            ->select('id', 'settings')
            ->orderBy('id')
            ->chunk(200, function ($tenants) {
                foreach ($tenants as $tenant) {
                    $settings = json_decode((string) $tenant->settings, true);
                    $settings = is_array($settings) ? $settings : [];

                    if (in_array($settings['leave_year'] ?? null, ['ethiopian', 'gregorian'], true)) {
                        continue;
                    }

                    $settings['leave_year'] = $this->hasRecordedLeave((int) $tenant->id) ? 'gregorian' : 'ethiopian';

                    DB::table('tenants')->where('id', $tenant->id)->update(['settings' => json_encode($settings)]);
                }
            });
    }

    /** Leave used, pending or carried under the old year numbers: the original predicate, on the query builder. */
    private function hasRecordedLeave(int $tenantId): bool
    {
        return DB::table('leave_balances')
            ->where('tenant_id', $tenantId)
            ->where(fn ($q) => $q->where('used_days', '>', 0)
                ->orWhere('pending_days', '>', 0)
                ->orWhere('carried_days', '>', 0))
            ->exists();
    }

    public function down(): void
    {
        // Data backfill only. Removing the setting would move every
        // organisation onto the new default, not back to where it was.
    }
};
