<?php

declare(strict_types=1);

use Barryvdh\DomPDF\Facade\Pdf;
use Tests\Accuracy\Restated\CarriageReturnPdf;
use Tests\Accuracy\Restated\PdfText;

/*
 * The reader the payslip and timesheet checks stand on. A compressed stream is
 * binary, and its last byte is the low byte of the zlib checksum: about one
 * stream in 256 that DomPDF writes ends in a carriage return. The reader found
 * streams with `stream\r?\n(.*?)\r?\nendstream`, whose `\r?` took that byte as
 * part of the line break. The stream came back one byte short, did not inflate,
 * was skipped without a word, and the page read as no text at all: "no row for
 * 'basic' was printed (rows read: [])" on whichever payslip's bytes happened to
 * end that way (BASELINE §25cg). A stream is now read by the length its own
 * dictionary declares, and one that does not inflate is an error.
 */

it('reads a content stream whose compressed bytes end in a carriage return', function (): void {
    $compressed = CarriageReturnPdf::compressed(CarriageReturnPdf::run('34', '500', 'Basic salary')."\n".CarriageReturnPdf::run('200', '500', '8,800.00 ETB'));
    expect($compressed)->toEndWith("\r");

    expect(array_column(PdfText::runs(CarriageReturnPdf::around($compressed)), 'text'))->toBe(['Basic salary', '8,800.00 ETB']);
});

it('reads a real DomPDF page whose content stream ends in a carriage return', function (): void {
    // A page in the payslip's font, subset as the payslip is, so the text is UTF-16BE.
    $pdf = Pdf::loadHTML("<body style=\"font-family: 'DejaVu Sans'\"><p>Basic salary</p><p>8,800.00 ETB</p></body>")
        ->setOption('isFontSubsettingEnabled', true)
        ->output();
    expect(array_column(PdfText::runs($pdf), 'text'))->toBe(['Basic salary', '8,800.00 ETB']);

    // The same file with nothing changed but its content stream and that stream's /Length.
    expect(array_column(PdfText::runs(CarriageReturnPdf::from($pdf)), 'text'))->toBe(['Basic salary', '8,800.00 ETB']);
});

it('fails loudly on a compressed stream that does not inflate, rather than reading no text', function (): void {
    $broken = substr((string) gzcompress(CarriageReturnPdf::run('34', '500', 'Basic salary'), 6), 0, -1);

    expect(fn () => PdfText::runs(CarriageReturnPdf::around($broken)))->toThrow(RuntimeException::class, 'did not inflate');
});

it('fails loudly on a PDF that draws no text, rather than reading no rows', function (): void {
    expect(fn () => PdfText::runs("%PDF-1.7\n1 0 obj\n<< /Type /Catalog >>\nendobj\n%%EOF\n"))->toThrow(RuntimeException::class, 'no content stream that draws text');
});
