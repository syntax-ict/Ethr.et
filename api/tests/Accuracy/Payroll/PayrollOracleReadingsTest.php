<?php

declare(strict_types=1);

use Tests\Accuracy\Oracle\Payroll\PayslipOracle;
use Tests\Accuracy\Oracle\Undecided;

$build = static function (array $over = []): array {
    $base = [
        'id' => 'GP-RDG-001',
        'rule' => ['PYR-PER-01'],
        'source' => 'register',
        'period' => ['start' => '2026-10-01', 'end' => '2026-10-31', 'pagume_days' => 0],
        'org' => [],
        'employees' => ['E' => [
            'status' => 'confirmed', 'hire_date' => '2020-01-01', 'termination_date' => null, 'deleted' => false,
            'nationality' => 'ethiopian', 'salary_cents' => 880000, 'inputs' => [],
        ]],
    ];

    return array_replace_recursive($base, $over);
};

$pagume = ['start' => '2026-09-06', 'end' => '2026-09-10', 'pagume_days' => 5];
$transport = ['transport' => ['type' => 'fixed', 'amount_cents' => 60000, 'taxable' => false]];
$bank = ['PYR-BANK-04', 'PYR-BANK-05', 'PYR-BANK-06'];

// Each row: [question, who ('run' or an employee code), field, rules, value]
$boundary = static fn (): array => [
    'PYR-PAG-06 basic 600,000, 5-day Pagume' => [
        $build(['period' => $pagume, 'employees' => ['E' => ['salary_cents' => 600000]]]),
        'E', 'period_basic', ['PYR-PAG-06'], 600000,
    ],
    'PYR-ALW-07 transport 60,000' => [
        $build(['period' => $pagume, 'org' => ['pagume' => 'daily_rate', 'allowances' => $transport], 'employees' => ['E' => ['salary_cents' => 600000]]]),
        'E', 'allowance.transport', ['PYR-ALW-07'], 60000,
    ],
    'PYR-PEN-11 diplomatic_mission' => [
        $build(['org' => ['organization_type' => 'diplomatic_mission'], 'employees' => ['E' => ['salary_cents' => 1000000]]]),
        'E', 'employee_pension', ['PYR-PEN-11'], 70000,
    ],
    'PYR-PEN-14 domestic_worker' => [
        $build(['employees' => ['E' => ['salary_cents' => 1000000, 'domestic_worker' => true]]]),
        'E', 'employee_pension', ['PYR-PEN-14'], 70000,
    ],
    'PYR-PRO-05 termination before the period start' => [
        $build(['employees' => ['E' => ['salary_cents' => 930000, 'termination_date' => '2026-09-20']]]),
        'E', 'days_employed', ['PYR-PRO-05'], 31,
    ],
    'PYR-BANK after_approval.delete' => [
        $build(['run' => 'approve', 'after_approval' => ['delete' => ['E']]]),
        'run', 'bank.total', $bank, 683400,
    ],
];

// The same inputs one step off the boundary: the field comes back answered with this value.
$control = static fn (): array => [
    'PYR-PAG-06 a period that is not Pagume alone' => [
        $build(['period' => ['start' => '2026-09-06', 'end' => '2026-09-12', 'pagume_days' => 5], 'employees' => ['E' => ['salary_cents' => 600000]]]),
        'E', 'period_basic', 600000,
    ],
    'PYR-ALW-07 full_month' => [
        $build(['period' => $pagume, 'org' => ['allowances' => $transport], 'employees' => ['E' => ['salary_cents' => 600000]]]),
        'E', 'allowance.transport', 60000,
    ],
    'PYR-PEN-11 a private organisation' => [
        $build(['org' => ['organization_type' => 'private'], 'employees' => ['E' => ['salary_cents' => 1000000]]]),
        'E', 'employee_pension', 70000,
    ],
    'PYR-PEN-14 not a domestic worker' => [
        $build(['employees' => ['E' => ['salary_cents' => 1000000, 'domestic_worker' => false]]]),
        'E', 'employee_pension', 70000,
    ],
    'PYR-PRO-05 termination on the period start' => [
        $build(['employees' => ['E' => ['salary_cents' => 930000, 'termination_date' => '2026-10-01']]]),
        'E', 'days_employed', 1,
    ],
    'PYR-BANK nobody deleted' => [
        $build(['run' => 'approve']),
        'run', 'bank.total', 683400,
    ],
];

it('answers a field on a boundary as Undecided with its rule and the baseline value', function (array $question, string $who, string $field, array $rules, int $literal): void {
    $statutory = require __DIR__.'/fixtures/statutory.php';
    $out = PayslipOracle::compute($question, $statutory);
    $value = $who === 'run' ? $out['run'][$field] : $out['employees'][$who][$field];

    expect($value)->toBeInstanceOf(Undecided::class);
    expect($value->rules)->toBe($rules);
    expect($value->literal)->toBe($literal);
})->with($boundary);

it('answers the same field one step off the boundary', function (array $question, string $who, string $field, int $expected): void {
    $statutory = require __DIR__.'/fixtures/statutory.php';
    $out = PayslipOracle::compute($question, $statutory);
    $value = $who === 'run' ? $out['run'][$field] : $out['employees'][$who][$field];

    expect($value)->toBe($expected);
})->with($control);
