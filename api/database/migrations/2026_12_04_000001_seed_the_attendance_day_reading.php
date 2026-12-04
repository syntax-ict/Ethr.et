<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Which work dates are read as a day (AR-MIN-08, AR-MIN-09, AR-OT-14; ruled by
 * the owner through the development session on 2026-12-01, amended 2026-12-02;
 * no accountant has signed).
 *
 * Two locked platform rows of the payroll domain, `attendance.day_reading`:
 * `per_record` from 2016-07-08 to 2026-12-31 (a record's own worked, late and
 * early minutes, the longest of overlapping records paying), and `day` from
 * 2027-01-01 (a day's minutes read from the union of its records, one carrier
 * paying overlapping overtime on the group's span). The reading depends on the
 * work date alone; an organisation cannot change it.
 *
 * Seeds rows only: no column, no table. The code reads the rule through
 * `StatutoryRules` and, with no row on file, reads every date the old way, so a
 * deploy that runs before this migration changes nothing and throws nothing.
 * Guarded, so a run that failed partway can be run again.
 */
return new class extends Migration
{
    private const VERSION = '2026.12.2';

    public function up(): void
    {
        $now = now();
        $versionId = DB::table('profile_versions')->where('version', self::VERSION)->value('id');

        if ($versionId === null) {
            $versionId = DB::table('profile_versions')->insertGetId([
                'public_id' => (string) Str::ulid(),
                'version' => self::VERSION,
                'organization_type' => null,
                'published_at' => $now,
                'notes' => 'How a day of attendance is read: record by record until 2026-12-31, as a day from 2027-01-01.',
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        foreach (self::rows() as $row) {
            $exists = DB::table('statutory_parameters')
                ->whereNull('tenant_id')
                ->whereNull('organization_type')
                ->where('code', 'attendance.day_reading')
                ->where('effective_from', $row['from'])
                ->exists();

            if ($exists) {
                continue;
            }

            DB::table('statutory_parameters')->insert([
                'public_id' => (string) Str::ulid(),
                'tenant_id' => null,
                'organization_type' => null,
                'code' => 'attendance.day_reading',
                'domain' => 'payroll',
                'value' => json_encode($row['value']),
                'tenant_overridable' => false,
                'enforcement' => 'locked',
                'floor_direction' => null,
                'profile_version_id' => $versionId,
                'legal_reference' => "Owner's ruling 2026-12-01 through the development session; no accountant has signed",
                'confirmed' => false,
                'note' => $row['note'],
                'effective_from' => $row['from'],
                'effective_to' => $row['to'],
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        DB::table('statutory_parameters')->whereNull('tenant_id')->where('code', 'attendance.day_reading')->delete();
        DB::table('profile_versions')->where('version', self::VERSION)->delete();
    }

    /** @return list<array{value: string, from: string, to: string|null, note: string}> */
    private static function rows(): array
    {
        return [
            ['value' => 'per_record', 'from' => '2016-07-08', 'to' => '2026-12-31',
                'note' => 'A record\'s own worked, late and early minutes; of overlapping records the longest pays overtime.'],
            ['value' => 'day', 'from' => '2027-01-01', 'to' => null,
                'note' => 'A day\'s worked, late, early and missed minutes are read from the union of its records; overlapping records pay overtime once, on a carrier rated with the group\'s span.'],
        ];
    }
};
