<?php

declare(strict_types=1);

namespace Tests\Accuracy\Restated;

use RuntimeException;

/**
 * PDFs whose content stream ends in a carriage return, for PdfTextTest: the
 * bytes that made a payslip read as no rows at all (BASELINE §25cg).
 *
 * Static only: Pest loads every test file into one process.
 */
final class CarriageReturnPdf
{
    /** A one-object PDF around one compressed content stream, written as DomPDF writes it. */
    public static function around(string $compressed): string
    {
        return "%PDF-1.7\n3 0 obj\n<< /Filter /FlateDecode\n/Length ".strlen($compressed)." >>\nstream\n{$compressed}\nendstream\nendobj\n%%EOF\n";
    }

    /** A run of text as DomPDF draws it, at a position given as DomPDF prints one: UTF-16BE inside a TJ array. */
    public static function run(string $x, string $y, string $text): string
    {
        return "BT {$x} {$y} Td /F1 9.0 Tf [(".mb_convert_encoding($text, 'UTF-16BE', 'UTF-8').')] TJ ET';
    }

    /**
     * The drawing operators compressed as DomPDF compresses them, with a PDF comment
     * appended so that the bytes end in a carriage return. The last byte is the low
     * byte of the Adler-32 sum, one more than the byte total: each `a` (97, odd)
     * moves it on by 97, so 256 of them pass every value. The page draws the same.
     */
    public static function compressed(string $content): string
    {
        for ($k = 0; $k < 1024; $k++) {
            $compressed = (string) gzcompress($content."\n% ".str_repeat('a', $k), 6);
            if (str_ends_with($compressed, "\r")) {
                return $compressed;
            }
        }

        throw new RuntimeException('no comment length made the stream end in a carriage return');
    }

    /** The same PDF with its content stream (the one that draws text) recompressed to end in a carriage return. */
    public static function from(string $pdf): string
    {
        preg_match_all('/\/Length (\d+) >>\nstream\n/', $pdf, $found, PREG_OFFSET_CAPTURE | PREG_SET_ORDER);
        foreach ($found as $m) {
            $data = substr($pdf, $m[0][1] + strlen($m[0][0]), (int) $m[1][0]);
            $inflated = @gzuncompress($data);
            if ($inflated !== false && str_contains($inflated, ' Td ')) {
                $compressed = self::compressed($inflated);
                $header = (string) preg_replace('/\/Length \d+ >>/', '/Length '.strlen($compressed).' >>', $m[0][0]);

                return str_replace($m[0][0].$data, $header.$compressed, $pdf);
            }
        }

        throw new RuntimeException('the PDF has no content stream that draws text');
    }
}
