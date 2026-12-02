<?php

declare(strict_types=1);

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/*
 * The employment.framework rows that cite the Federal Civil Servants
 * Proclamation say 1353/2025, the number of the law, not 1353/2024. The
 * migration changes the two text columns of the platform's own three rows and
 * nothing else.
 */
function platformFrameworkRows(): Collection
{
    return DB::table('statutory_parameters')
        ->where('code', 'employment.framework')
        ->whereNull('tenant_id')
        ->get();
}

function citationMigration(): object
{
    return require base_path('database/migrations/2026_12_03_000002_correct_the_civil_servants_proclamation_citation.php');
}

it('cites 1353/2025 and no row cites 1353/2024 after migrate', function () {
    $rows = platformFrameworkRows();

    expect($rows)->not->toBeEmpty();
    foreach ($rows as $row) {
        expect((string) $row->legal_reference)->not->toContain('1353/2024');
    }
    foreach (['government', 'regional_government', 'public_enterprise'] as $type) {
        expect((string) $rows->firstWhere('organization_type', $type)->legal_reference)->toContain('1353/2025');
    }
    expect(DB::table('statutory_parameters')->where('legal_reference', 'like', '%1353/2024%')->count())->toBe(0);
});

it('changes no value and no date, runs twice safely, and restores the old text on down', function () {
    $shape = fn (Collection $rows): array => $rows->map(fn ($r) => [$r->organization_type, $r->value, $r->effective_from, $r->tenant_id])->all();
    $before = $shape(platformFrameworkRows());

    $migration = citationMigration();
    $migration->down();

    expect(platformFrameworkRows()->firstWhere('organization_type', 'government')->legal_reference)
        ->toBe('Federal Civil Servants Proclamation No. 1353/2024, Arts. 2 and 3');

    $migration->up();
    $migration->up();

    expect(platformFrameworkRows()->firstWhere('organization_type', 'government')->legal_reference)
        ->toBe('Federal Civil Servants Proclamation No. 1353/2025, Arts. 2 and 3');
    expect($shape(platformFrameworkRows()))->toBe($before);
});

it('leaves an organisation own row alone', function () {
    $tenant = createTenant();
    DB::table('statutory_parameters')->insert([
        'public_id' => (string) Str::ulid(), 'tenant_id' => $tenant->id, 'organization_type' => 'government',
        'code' => 'employment.framework', 'domain' => 'employment', 'value' => json_encode('federal_civil_service'),
        'tenant_overridable' => true, 'enforcement' => 'advisory',
        'legal_reference' => 'Federal Civil Servants Proclamation No. 1353/2024, Arts. 2 and 3',
        'note' => 'Our own note', 'confirmed' => false,
        'effective_from' => '2025-01-09', 'created_at' => now(), 'updated_at' => now(),
    ]);

    citationMigration()->up();

    $own = DB::table('statutory_parameters')->where('tenant_id', $tenant->id)->where('code', 'employment.framework')->first();
    expect($own->legal_reference)->toBe('Federal Civil Servants Proclamation No. 1353/2024, Arts. 2 and 3');
});
