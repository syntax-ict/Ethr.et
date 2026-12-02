<?php

declare(strict_types=1);

/*
 * phpunit.mutation.xml is the ordinary suite the mutation plugin judges mutants
 * with. The plugin's first pass is a serial Pest run, and a serial Pest run
 * collects none of the file elements of a suite that also has directory
 * elements: 0 of 7 files, 102 tests, measured 2026-12-02, while a parallel run
 * found them. Every test named that way judged no mutant, so a survivor could be
 * one an existing test already catches.
 */

it('names no file element in the ordinary mutation suite', function () {
    $xml = simplexml_load_file(dirname(__DIR__, 2).'/phpunit.mutation.xml');

    expect($xml)->not->toBeFalse();
    expect($xml->xpath('//testsuite/file'))->toBe([]);
});

it('names a test file for every prefixed directory element in the ordinary mutation suite', function () {
    $xml = simplexml_load_file(dirname(__DIR__, 2).'/phpunit.mutation.xml');
    $named = $xml->xpath('//testsuite/directory[@prefix]');

    expect($named)->not->toBe([]);

    foreach ($named as $directory) {
        $prefix = (string) $directory['prefix'];
        $suffix = (string) $directory['suffix'];
        $found = glob(dirname(__DIR__, 2).'/'.$directory.'/'.$prefix.'*'.$suffix) ?: [];

        expect($found)->toHaveCount(1, "{$prefix}{$suffix} matches no single file in {$directory}");
    }
});
