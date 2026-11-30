<?php

declare(strict_types=1);

use App\Models\Employee;
use App\Services\Report\TimesheetReport;
use App\Support\ReaderDates;
use Carbon\Carbon;
use Tests\Accuracy\Restated\TimesheetFigures;
use Tests\Accuracy\Restated\TimesheetFixture;
use Tests\Accuracy\Restated\TimesheetOutputs;

/*
 * The owner's ruling of 2026-11-30 (GR-TIMESHEET-001): a total of hours is
 * computed from the minutes it covers and rounded once for display; a footer
 * never adds rows that were already rounded. Plain assertions, no findings
 * list: on the fixture the three rows read 34.5, 84.2 and 32.2 (150.9 added),
 * and the 9,050 minutes they cover read 150.8.
 */

it('takes the grand total of worked hours from the minutes, on the grid, the workbook and the PDF', function (string $output): void {
    $f = TimesheetFixture::build();
    try {
        $employees = Employee::query()->where('tenant_id', $f['tenant']->id)->orderBy('name')->get()->all();
        $filters = ['from' => TimesheetFixture::FROM, 'to' => TimesheetFixture::TO];
        $reader = ReaderDates::forTenant($f['tenant'], 'en')->withCalendar('gregorian');
        $rateColumns = TimesheetFigures::rateColumns($f['tenant']->id, Carbon::parse(TimesheetFixture::FROM));

        $ledger = TimesheetOutputs::ledger($f['tenant'], $employees, TimesheetFixture::FROM, TimesheetFixture::TO);
        $minutes = array_map(static fn (array $row): int => $row['totals']['worked_minutes'], array_values($ledger['employees']));
        $read = match ($output) {
            'grid' => TimesheetOutputs::grid($f['tenant'], $f['viewer'], $filters, $rateColumns),
            'xlsx' => TimesheetOutputs::xlsx($f['tenant'], $f['viewer'], $filters, $reader, $rateColumns),
            'pdf' => TimesheetOutputs::pdf($f['tenant'], $f['viewer'], $filters, $reader, $rateColumns, count($ledger['days'])),
        };
    } finally {
        Carbon::setTestNow();
    }

    $rowsAdded = round(array_sum(array_map(static fn (int $m): float => round($m / 60, 1), $minutes)), 1);
    $fromMinutes = round(array_sum($minutes) / 60, 1);

    // The fixture must keep showing the difference, or this test proves nothing.
    expect($rowsAdded)->not->toBe($fromMinutes);
    expect(array_sum($minutes))->toBe(9050);
    expect($read['total']['worked_hours'])->toBe(TimesheetFigures::hours(array_sum($minutes)))->toBe('150.8');
})->with(['grid', 'xlsx', 'pdf']);

it('takes every subtotal of hours on the grid from minutes', function (): void {
    $f = TimesheetFixture::build();
    try {
        $employees = Employee::query()->with('department')->where('tenant_id', $f['tenant']->id)->orderBy('name')->get()->all();
        $ledger = TimesheetOutputs::ledger($f['tenant'], $employees, TimesheetFixture::FROM, TimesheetFixture::TO);
        $grid = app(TimesheetReport::class)->grid($f['tenant'], $f['viewer'], ['from' => TimesheetFixture::FROM, 'to' => TimesheetFixture::TO], 1, 200, true);
    } finally {
        Carbon::setTestNow();
    }

    $byDepartment = [];
    foreach (array_values($ledger['employees']) as $row) {
        $byDepartment[$row['employee']->department->public_id][] = $row['totals'];
    }
    expect($grid['department_subtotals'])->toHaveCount(count($byDepartment));

    $hours = static fn (int $minutes): float => round($minutes / 60, 1);
    $sets = [['all', $grid['totals'], array_merge(...array_values($byDepartment))]];
    foreach ($grid['department_subtotals'] as $group) {
        $sets[] = [$group['department']->name, $group['totals'], $byDepartment[$group['department']->public_id]];
    }

    foreach ($sets as [$label, $shown, $people]) {
        $sum = static fn (callable $take): int => (int) array_sum(array_map($take, $people));
        expect($shown['worked_hours'])->toBe($hours($sum(fn (array $t): int => $t['worked_minutes'])), "{$label} worked");
        expect($shown['scheduled_hours'])->toBe($hours($sum(fn (array $t): int => $t['scheduled_minutes'])), "{$label} scheduled");
        expect($shown['short_hours'])->toBe($hours($sum(fn (array $t): int => $t['short_minutes'])), "{$label} short");
        expect($shown['overtime_hours'])->toBe($hours($sum(fn (array $t): int => array_sum($t['overtime']))), "{$label} overtime");
        foreach (TimesheetReport::OVERTIME_FIELDS as $type => $field) {
            expect($shown[$field])->toBe($hours($sum(fn (array $t): int => $t['overtime'][$type] ?? 0)), "{$label} {$field}");
        }
    }
});
