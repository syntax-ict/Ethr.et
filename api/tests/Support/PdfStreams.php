<?php

declare(strict_types=1);

namespace Tests\Support;

use RuntimeException;

/**
 * The streams of a PDF, for tests that read what a page prints.
 *
 * Each stream is taken by the `/Length` its own dictionary declares, never by
 * searching for `endstream`: the bytes of a compressed stream are binary, and a
 * pattern that allows `\r\n` before `endstream` takes a last data byte of `\r`
 * as part of the line break. About one compressed stream in 256 ends that way;
 * the stream then comes back one byte short and does not inflate (BASELINE §25cg,
 * where the payslip reader in tests/Accuracy/Restated met it).
 *
 * Static only: Pest loads every test file into one process.
 */
final class PdfStreams
{
    /** Every FlateDecode stream of the PDF, inflated, as one string. A stream that does not inflate is an error. */
    public static function inflated(string $pdf): string
    {
        $inflated = [];
        foreach (self::all($pdf) as $stream) {
            if (! $stream['flate']) {
                continue;
            }
            $text = @gzuncompress($stream['data']);
            if ($text === false) {
                throw new RuntimeException("a FlateDecode stream of {$stream['object']} did not inflate");
            }
            $inflated[] = $text;
        }
        if ($inflated === []) {
            throw new RuntimeException('the PDF has no FlateDecode stream');
        }

        return implode("\n", $inflated);
    }

    /**
     * Every stream of the PDF, read by the `/Length` its own dictionary declares.
     *
     * @return list<array{object: string, flate: bool, data: string}>
     */
    public static function all(string $pdf): array
    {
        if (! str_starts_with($pdf, '%PDF-')) {
            throw new RuntimeException('not a PDF: it starts '.json_encode(substr($pdf, 0, 8)));
        }

        $streams = [];
        $offset = 0;
        while (($matched = preg_match('/(\d+ \d+) obj\s*<<((?:(?!endobj).)*?)>>\s*stream\r?\n/s', $pdf, $m, PREG_OFFSET_CAPTURE, $offset)) === 1) {
            $object = $m[1][0];
            if (preg_match('/\/Length\s+(\d+)(?!\s+\d+\s+R)/', $m[2][0], $length) !== 1) {
                throw new RuntimeException("the stream of object {$object} declares no direct /Length");
            }
            $start = $m[0][1] + strlen($m[0][0]);
            $data = substr($pdf, $start, (int) $length[1]);
            $offset = $start + strlen($data);
            if (preg_match('/\G\r?\n?endstream/', $pdf, $end, 0, $offset) !== 1) {
                throw new RuntimeException("the stream of object {$object} does not end where its /Length {$length[1]} says");
            }
            $streams[] = ['object' => "object {$object}", 'flate' => str_contains($m[2][0], '/FlateDecode'), 'data' => $data];
        }
        // A pattern that gives up (a backtrack or JIT limit) returns false, not 0:
        // stopping there would read the rest of the file as nothing.
        if ($matched === false) {
            throw new RuntimeException('the PDF could not be searched for streams: '.preg_last_error_msg());
        }

        return $streams;
    }
}
