<?php

declare(strict_types=1);

use App\Enums\UserRole;
use App\Models\PayrollRun;
use App\Models\Tenant;
use App\Services\Payroll\RunRegisterService;

/*
 * PYR-PAG-06, ruled by the owner through the development session on
 * 2026-12-01; no accountant has signed. A run whose period ends the day before
 * a Pagume, starts the day after it, or holds part of it, while any day of
 * that Pagume is in no live run of the organisation, carries the pre-approval
 * warning `pagume_gap` naming those dates. A warning, never a block.
 */

function gapRun(Tenant $tenant, string $start, string $end, string $status = 'completed'): PayrollRun
{
    return PayrollRun::factory()->create([
        'tenant_id' => $tenant->id,
        'period_start' => $start,
        'period_end' => $end,
        'period_label' => date('F Y', strtotime($start)),
        'status' => $status,
    ]);
}

/** @return array{count: int, ethiopian_year: int|null, start: string|null, end: string|null, dates: list<string>} */
function gapOf(PayrollRun $run, bool $checks = true): array
{
    return app(RunRegisterService::class)->register($run, $checks)['pagume_gap'];
}

it('lists the whole Pagume when a Nehase run ends the day before it and nothing else covers it', function () {
    $tenant = createTenant();
    actingAsUser(['role' => UserRole::FINANCE_ADMIN], $tenant);
    $run = gapRun($tenant, '2026-08-07', '2026-09-05');

    expect(gapOf($run))->toBe([
        'count' => 5,
        'ethiopian_year' => 2018,
        'start' => '2026-09-06',
        'end' => '2026-09-10',
        'dates' => ['2026-09-06', '2026-09-07', '2026-09-08', '2026-09-09', '2026-09-10'],
    ]);
});

it('lists the Pagume of a Meskerem run that starts the day after it', function () {
    $tenant = createTenant();
    actingAsUser(['role' => UserRole::FINANCE_ADMIN], $tenant);
    $run = gapRun($tenant, '2026-09-11', '2026-10-10');

    expect(gapOf($run)['dates'])->toBe(['2026-09-06', '2026-09-07', '2026-09-08', '2026-09-09', '2026-09-10']);
});

it('lists the days of a six-day Pagume', function () {
    $tenant = createTenant();
    actingAsUser(['role' => UserRole::FINANCE_ADMIN], $tenant);
    $run = gapRun($tenant, '2027-08-07', '2027-09-05');

    $gap = gapOf($run);

    expect($gap['count'])->toBe(6)
        ->and($gap['ethiopian_year'])->toBe(2019)
        ->and($gap['start'])->toBe('2027-09-06')
        ->and($gap['end'])->toBe('2027-09-11');
});

it('lists nothing when a live run holds the Pagume', function () {
    $tenant = createTenant();
    actingAsUser(['role' => UserRole::FINANCE_ADMIN], $tenant);
    $nehase = gapRun($tenant, '2026-08-07', '2026-09-05');
    gapRun($tenant, '2026-09-06', '2026-10-10', 'approved');

    expect(gapOf($nehase)['count'])->toBe(0)
        ->and(gapOf($nehase)['dates'])->toBe([]);
});

it('lists nothing when the run itself holds all of the Pagume', function () {
    $tenant = createTenant();
    actingAsUser(['role' => UserRole::FINANCE_ADMIN], $tenant);
    $run = gapRun($tenant, '2026-08-07', '2026-09-10');

    expect(gapOf($run)['count'])->toBe(0);
});

it('does not count a voided or a failed run that covers the Pagume', function () {
    $tenant = createTenant();
    actingAsUser(['role' => UserRole::FINANCE_ADMIN], $tenant);
    $nehase = gapRun($tenant, '2026-08-07', '2026-09-05');
    gapRun($tenant, '2026-09-06', '2026-10-10', 'voided');
    gapRun($tenant, '2026-09-06', '2026-10-10', 'failed');

    expect(gapOf($nehase)['count'])->toBe(5);
});

it('lists only the days no run covers when a run ends inside the Pagume', function () {
    $tenant = createTenant();
    actingAsUser(['role' => UserRole::FINANCE_ADMIN], $tenant);
    $run = gapRun($tenant, '2026-08-09', '2026-09-08');

    $gap = gapOf($run);

    expect($gap['dates'])->toBe(['2026-09-09', '2026-09-10'])
        ->and($gap['count'])->toBe(2)
        ->and($gap['start'])->toBe('2026-09-09')
        ->and($gap['end'])->toBe('2026-09-10');
});

it('counts the days of another run that fill the gap', function () {
    $tenant = createTenant();
    actingAsUser(['role' => UserRole::FINANCE_ADMIN], $tenant);
    $nehase = gapRun($tenant, '2026-08-07', '2026-09-05');
    gapRun($tenant, '2026-09-06', '2026-09-08');

    expect(gapOf($nehase)['dates'])->toBe(['2026-09-09', '2026-09-10']);
});

it('lists nothing for a run that is not next to a Pagume', function () {
    $tenant = createTenant();
    actingAsUser(['role' => UserRole::FINANCE_ADMIN], $tenant);

    expect(gapOf(gapRun($tenant, '2026-08-01', '2026-08-31'))['count'])->toBe(0)
        ->and(gapOf(gapRun($tenant, '2026-10-11', '2026-11-09'))['count'])->toBe(0);
});

it('does not count another organisation\'s run', function () {
    $tenant = createTenant(['subdomain' => 'this-org']);
    $other = createTenant(['subdomain' => 'other-org']);
    actingAsUser(['role' => UserRole::FINANCE_ADMIN], $tenant);
    $nehase = gapRun($tenant, '2026-08-07', '2026-09-05');
    gapRun($other, '2026-09-06', '2026-10-10', 'approved');

    expect(gapOf($nehase)['count'])->toBe(5);
});

it('shows the same warning under daily_rate', function () {
    $tenant = createTenant();
    $tenant->update(['settings' => ['pagumen_proration_strategy' => 'daily_rate']]);
    actingAsUser(['role' => UserRole::FINANCE_ADMIN], $tenant);
    $run = gapRun($tenant, '2026-08-07', '2026-09-05');

    expect(gapOf($run)['count'])->toBe(5);
});

it('reads nothing when the checks are off', function () {
    $tenant = createTenant();
    actingAsUser(['role' => UserRole::FINANCE_ADMIN], $tenant);
    $run = gapRun($tenant, '2026-08-07', '2026-09-05');

    expect(gapOf($run, false))->toBe(['count' => 0, 'ethiopian_year' => null, 'start' => null, 'end' => null, 'dates' => []]);
});

it('is on the register endpoint', function () {
    $tenant = createTenant();
    actingAsUser(['role' => UserRole::FINANCE_ADMIN], $tenant);
    $run = gapRun($tenant, '2026-08-07', '2026-09-05');

    test()->getJson("http://{$tenant->subdomain}.ethr.test/api/v1/payroll/runs/{$run->public_id}/register")
        ->assertOk()
        ->assertJsonPath('pagume_gap.count', 5)
        ->assertJsonPath('pagume_gap.start', '2026-09-06')
        ->assertJsonPath('pagume_gap.end', '2026-09-10');
});

it('lists the uncovered days of every Pagume a long run touches', function () {
    $tenant = createTenant();
    actingAsUser(['role' => UserRole::FINANCE_ADMIN], $tenant);
    $run = gapRun($tenant, '2026-09-11', '2027-09-05');

    $gap = gapOf($run);

    expect($gap['count'])->toBe(11)
        ->and($gap['ethiopian_year'])->toBe(2018)
        ->and($gap['start'])->toBe('2026-09-06')
        ->and($gap['end'])->toBe('2027-09-11')
        ->and($gap['dates'])->toHaveCount(11)
        ->and($gap['dates'][0])->toBe('2026-09-06')
        ->and($gap['dates'][5])->toBe('2027-09-06');
});
