<?php

declare(strict_types=1);

use Tests\Support\MutationTelemetry;

/**
 * Builds the --filter value the way pest-plugin-mutate's MutationTest::start() does.
 *
 * @param  array<int, string>  $ids
 */
function mutationFilterFor(array $ids): string
{
    $filters = [];
    foreach ($ids as $test) {
        preg_match('/\\\\([a-zA-Z0-9]*)::(__pest_evaluable_)?([^#]*)"?/', $test, $matches);
        if ($matches[2] === '__pest_evaluable_') {
            $filters[] = $matches[1].'::(.*)'.str_replace(['__', '_'], ['.{1,2}', '.'], $matches[3]);
        } else {
            $filters[] = $matches[1].'::(.*)'.$matches[3];
        }
    }

    return '/'.implode('|', array_unique($filters)).'/i';
}

/**
 * @return array<int, string>
 */
function mutationIds(int $classes, int $perClass, bool $long = false): array
{
    $ids = [];
    for ($c = 1; $c <= $classes; $c++) {
        for ($t = 1; $t <= $perClass; $t++) {
            $name = $long ? "it_checks_a_long_described_attendance_rule_number_{$t}_in_class_{$c}" : "it_does_{$t}";
            $ids[] = "P\\Tests\\Feature\\Attendance\\Sub{$c}\\ClassNo{$c}Test::__pest_evaluable_{$name}#dataset {$t}";
        }
    }

    return $ids;
}

it('collapses a line with more than the threshold to one entry per class', function () {
    $ids = [];
    foreach (['AaTest' => 20, 'BbTest' => 20, 'CcTest' => 11] as $class => $n) {
        for ($i = 1; $i <= $n; $i++) {
            $ids[] = "P\\Tests\\Feature\\{$class}::__pest_evaluable_it_does_{$i}";
        }
    }
    expect($ids)->toHaveCount(51);

    $out = MutationTelemetry::collapseLineCoverage([10 => $ids], 50);

    expect($out[10])->toBe([
        'P\\Tests\\Feature\\AaTest::',
        'P\\Tests\\Feature\\BbTest::',
        'P\\Tests\\Feature\\CcTest::',
    ]);
});

it('leaves a line with exactly the threshold, empty lines and null lines alone', function () {
    $fifty = array_slice(mutationIds(5, 10), 0, 50);
    $input = [1 => $fifty, 2 => [], 3 => null, 4 => ['P\\Tests\\Unit\\XTest::__pest_evaluable_it_a']];

    expect(MutationTelemetry::collapseLineCoverage($input, 50))->toBe($input);
});

it('does not count dataset suffixes as extra classes and keeps every class', function () {
    $ids = mutationIds(4, 20); // 80 ids, each with a "#dataset" suffix

    $out = MutationTelemetry::collapseLineCoverage([7 => $ids], 50)[7];

    expect($out)->toHaveCount(4);
    foreach ($out as $entry) {
        expect($entry)->toEndWith('Test::')->and($entry)->not->toContain('#');
    }
    $inputClasses = array_unique(array_map(fn (string $id) => explode('::', $id)[0].'::', $ids));
    expect($out)->toEqual(array_values($inputClasses));
});

it('turns a collapsed id into a filter that matches every test of that class', function () {
    $filter = mutationFilterFor(['P\\Tests\\Feature\\Attendance\\FooTest::']);

    expect($filter)->toBe('/FooTest::(.*)/i')
        ->and(preg_match($filter, 'P\\Tests\\Feature\\Attendance\\FooTest::it does x'))->toBe(1)
        ->and(preg_match($filter, 'P\\Tests\\Feature\\Attendance\\BarTest::it does x'))->toBe(0);
});

it('documents the defect: 600 long ids make a filter PCRE cannot compile, collapsed ones do not', function () {
    $long = mutationIds(40, 15, long: true); // 600 ids across 40 classes
    expect($long)->toHaveCount(600);

    $uncollapsed = mutationFilterFor($long);
    expect(strlen($uncollapsed))->toBeGreaterThan(30000);
    // The bug as it happens: PHPUnit calls @preg_match, which returns false, and finds no test.
    // The size limit is a PCRE build setting; where it is not hit the filter still compiles.
    set_error_handler(static fn (): bool => true);
    try {
        $result = preg_match($uncollapsed, 'ClassNo1Test::it checks');
    } finally {
        restore_error_handler();
    }
    if ($result !== false) {
        $this->markTestIncomplete('This PCRE build compiled the 600-alternative filter; the defect needs a larger input here.');
    }
    expect($result)->toBeFalse();

    $collapsed = MutationTelemetry::collapseLineCoverage([1 => $long], 50)[1];
    expect($collapsed)->toHaveCount(40);
    $filter = mutationFilterFor($collapsed);
    expect(preg_match($filter, 'P\\Tests\\Feature\\Attendance\\Sub7\\ClassNo7Test::it does a thing'))->toBe(1);
});
