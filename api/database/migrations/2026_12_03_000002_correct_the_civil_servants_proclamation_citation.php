<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * The three employment.framework rows that cite the Federal Civil Servants
     * Proclamation said "No. 1353/2024". The law is Proclamation No. 1353/2025
     * (Federal Negarit Gazette 31st Year No. 13, 9 January 2025; an earlier
     * print is dated 10 July 2024 and the Ministry of Justice lists it as
     * 1353/2024). Only legal_reference and note change: no value, no date, no
     * row of any organisation's own. Nothing reads these two columns in logic,
     * so the gap between deploy and migrate is harmless.
     *
     * Each row is matched by its kind and its old text, so a second run
     * touches nothing, and down() restores the old text the same way.
     */
    public function up(): void
    {
        foreach (self::corrections() as $row) {
            $this->replace($row['type'], $row['old'], $row['new']);
        }
    }

    public function down(): void
    {
        foreach (self::corrections() as $row) {
            $this->replace($row['type'], $row['new'], $row['old']);
        }
    }

    /**
     * @param  array{reference: string, note: string}  $from
     * @param  array{reference: string, note: string}  $to
     */
    private function replace(string $type, array $from, array $to): void
    {
        DB::table('statutory_parameters')
            ->whereNull('tenant_id')
            ->where('code', 'employment.framework')
            ->where('organization_type', $type)
            ->where('legal_reference', $from['reference'])
            ->where('note', $from['note'])
            ->update([
                'legal_reference' => $to['reference'],
                'note' => $to['note'],
                'updated_at' => now(),
            ]);
    }

    /** @return list<array{type: string, old: array{reference: string, note: string}, new: array{reference: string, note: string}}> */
    private static function corrections(): array
    {
        $labour = 'Labour Proclamation No. 1156/2019, Art. 3';
        $oldCivil = 'Federal Civil Servants Proclamation No. 1353/2024';
        $newCivil = 'Federal Civil Servants Proclamation No. 1353/2025';
        $print = 'Federal Negarit Gazette 31st Year No. 13, 9 January 2025; the Ministry of Justice lists the law as 1353/2024.';

        return [
            [
                'type' => 'public_enterprise',
                'old' => [
                    'reference' => "{$labour}; {$oldCivil}, Art. 2",
                    'note' => 'A reading, not an express text: a public enterprise is outside the definition of a government office.',
                ],
                'new' => [
                    'reference' => "{$labour}; {$newCivil}, Art. 2",
                    'note' => 'A reading, not an express text: a public enterprise is outside the definition of a government office. 1353/2025 is the Federal Negarit Gazette 31st Year No. 13, 9 January 2025.',
                ],
            ],
            [
                'type' => 'government',
                'old' => [
                    'reference' => "{$oldCivil}, Arts. 2 and 3",
                    'note' => 'Two Gazette prints exist (10 December 2024 and 9 January 2025); the later date is used.',
                ],
                'new' => [
                    'reference' => "{$newCivil}, Arts. 2 and 3",
                    'note' => "Two Gazette prints exist (No. 34, 10 July 2024 and No. 13, 9 January 2025); the later date is used. {$print}",
                ],
            ],
            [
                'type' => 'regional_government',
                'old' => [
                    'reference' => "{$oldCivil}, Arts. 2 and 3",
                    'note' => 'The federal proclamation covers federal offices only. Each region has its own law; only a secondary copy of one (Amhara 171/2010) has been seen, and nothing relies on it.',
                ],
                'new' => [
                    'reference' => "{$newCivil}, Arts. 2 and 3",
                    'note' => 'The federal proclamation covers federal offices only. Each region has its own law; only a secondary copy of one (Amhara 171/2010) has been seen, and nothing relies on it. 1353/2025 is the Federal Negarit Gazette 31st Year No. 13, 9 January 2025.',
                ],
            ],
        ];
    }
};
