<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * What a month of Art. 85 sick leave is (LVR-SICK-07, ruled 2026-12-01 by the
 * owner through the development session; no counsel or accountant has signed)
 * and sick leave in probation (LVR-SICK-11).
 *
 * A month is M = max(`working_days_per_month`, ceil(13 x S / 12)), S the days the
 * person is scheduled in the 28 days from a period's first day. M is stored per
 * sick period, once, because it cannot be recomputed on every read: the floor
 * is an undated row and schedules are edited in place. A period whose first day
 * is before 2027-01-01 keeps `working_days_per_month`: the dated platform rows of
 * `leave.sick.month_rule` below.
 *
 * `leave_requests.statutory_tag` says what the law makes of a request:
 * `art81_3`, `suspension`, `probation_sick` or `absence`. Only `probation_sick`
 * is written today. A request with no tag is what it always was.
 *
 * The new column and table name no application class, so the migration runs the
 * same whatever comes after it. Until it has run, code that reads either of them
 * answers 500: deploy and migrate are one step.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Guarded, so a run that failed partway can be run again.
        if (! Schema::hasTable('sick_leave_periods')) {
            $this->createPeriods();
        }

        if (! Schema::hasColumn('leave_requests', 'statutory_tag')) {
            Schema::table('leave_requests', function (Blueprint $table): void {
                $table->string('statutory_tag', 20)->nullable();
            });
        }

        $this->seedRules();
    }

    private function createPeriods(): void
    {
        Schema::create('sick_leave_periods', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->date('first_day');
            // The kind the month was counted in: a period of calendar days and one of working days can start the same day.
            $table->boolean('calendar_days')->default(false);
            $table->unsignedSmallInteger('month_days');
            $table->unsignedSmallInteger('scheduled_days_28')->nullable();
            $table->unsignedSmallInteger('floor');
            $table->string('rule', 20);
            $table->timestamps();

            $table->unique(['tenant_id', 'employee_id', 'first_day', 'calendar_days'], 'sick_leave_periods_person_first_day_unique');
        });
    }

    private function seedRules(): void
    {
        $now = now();
        $versionId = DB::table('profile_versions')->where('version', '2026.12.1')->value('id');

        if ($versionId === null) {
            $versionId = DB::table('profile_versions')->insertGetId([
                'public_id' => (string) Str::ulid(),
                'version' => '2026.12.1',
                'organization_type' => null,
                'published_at' => $now,
                'notes' => 'What a month of Art. 85 sick leave is: the payroll days until 2026-12-31, the weekly days from 2027-01-01.',
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        foreach (self::rows() as $row) {
            $exists = DB::table('statutory_parameters')
                ->whereNull('tenant_id')
                ->whereNull('organization_type')
                ->where('code', 'leave.sick.month_rule')
                ->where('effective_from', $row['from'])
                ->exists();

            if ($exists) {
                continue;
            }

            DB::table('statutory_parameters')->insert([
                'public_id' => (string) Str::ulid(),
                'tenant_id' => null,
                'organization_type' => null,
                'code' => 'leave.sick.month_rule',
                'value' => json_encode($row['value']),
                'tenant_overridable' => false,
                'enforcement' => 'locked',
                'floor_direction' => null,
                'profile_version_id' => $versionId,
                'legal_reference' => 'Labour Proclamation No. 1156/2019, Art. 85; owner ruling 2026-12-01 (no counsel or accountant has signed)',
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
        DB::table('statutory_parameters')->whereNull('tenant_id')->where('code', 'leave.sick.month_rule')->delete();
        DB::table('profile_versions')->where('version', '2026.12.1')->delete();

        if (Schema::hasColumn('leave_requests', 'statutory_tag')) {
            Schema::table('leave_requests', function (Blueprint $table): void {
                $table->dropColumn('statutory_tag');
            });
        }

        Schema::dropIfExists('sick_leave_periods');
    }

    /** @return list<array{value: string, from: string, to: string|null, note: string}> */
    private static function rows(): array
    {
        return [
            ['value' => 'payroll_days', 'from' => '2016-07-08', 'to' => '2026-12-31',
                'note' => 'A month of sick leave is `payroll.working_days_per_month` days, whatever the person works.'],
            ['value' => 'weekly_days', 'from' => '2027-01-01', 'to' => null,
                'note' => 'A month is the larger of `payroll.working_days_per_month` and 13 x S / 12 rounded up, S the days scheduled in the 28 days from the first day of the period.'],
        ];
    }
};
