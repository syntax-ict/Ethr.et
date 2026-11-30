<?php

declare(strict_types=1);

namespace Tests\Accuracy;

use Tests\Accuracy\Oracle\NoOpinion;
use Tests\Accuracy\Oracle\Undecided;

/**
 * A case's hand values against the oracle's answer, field by field. This is the
 * only place that reads `expect`; the oracle itself never sees it. A field the
 * oracle has no opinion on is skipped; a field that depends on an Undecided
 * rule is reported as such and never counted as agreement or disagreement.
 */
final class OracleComparer
{
    /**
     * @param  array<string, mixed>  $case
     * @param  array<string, mixed>  $answer  from CaseAdapter::run()
     * @return array{mismatches: list<string>, undecided: list<array{field: string, rule: string, literal_agrees: bool}>, no_opinion: list<string>, agreed: int}
     */
    public static function compare(array $case, array $answer): array
    {
        $result = ['mismatches' => [], 'undecided' => [], 'no_opinion' => [], 'agreed' => 0];
        $expect = $case['expect'];

        foreach (['live', 'conflicts'] as $field) {
            if (array_key_exists($field, $expect)) {
                self::check($result, $field, $expect[$field], $answer[$field]);
            }
        }

        foreach ($expect['outcomes'] ?? [] as $i => $hand) {
            $mine = array_key_exists($i, $answer['outcomes']) ? $answer['outcomes'][$i] : new NoOpinion('no such punch');
            self::check($result, 'outcome of punch '.($i + 1), $hand, $mine ?? new NoOpinion('the register gives no outcome for this punch'));
        }

        foreach ($expect['days'] ?? [] as $date => $fields) {
            $day = $answer['days'][$date] ?? null;
            foreach ($fields as $key => $hand) {
                $field = $date.' '.$key;
                if ($day === null) {
                    self::check($result, $field, $hand, new NoOpinion('date not produced'));

                    continue;
                }

                match ($key) {
                    // The timesheet code is presentation: only "absent" is asserted from it.
                    'code' => self::check($result, $date.' absent', $hand === 'A', $day['absent']),
                    'overtime' => self::check($result, $field, self::buckets($hand), self::bucketsOf($day['overtime'])),
                    'metadata' => self::metadata($result, $date, $hand, $day['metadata']),
                    'records' => self::records($result, $date, $hand, $day['records'] ?? new NoOpinion('no records produced')),
                    'check_in', 'check_out' => self::check($result, $field, $hand, self::clock($hand, $day[$key])),
                    default => self::check($result, $field, $hand, array_key_exists($key, $day) ? $day[$key] : new NoOpinion('not produced')),
                };
            }
        }

        return $result;
    }

    /**
     * The oracle answers `Y-m-d H:i:s`. A hand value of `H:i` or `H:i:s` is
     * compared with the time part; one that carries a date, with the whole.
     */
    private static function clock(mixed $hand, mixed $mine): mixed
    {
        if ($mine instanceof Undecided) {
            return new Undecided(
                $mine->rules,
                self::clock($hand, $mine->literal),
                array_map(static fn (mixed $v): mixed => self::clock($hand, $v), $mine->values),
            );
        }
        if (! is_string($hand) || ! is_string($mine)) {
            return $mine;
        }

        $withDate = (bool) preg_match('/^\d{4}-\d{2}-\d{2} /', $hand);
        $shown = $withDate ? $mine : substr($mine, 11);
        $length = strlen($hand);
        if (($length === 5 || $length === 16) && str_ends_with($shown, ':00')) {
            return substr($shown, 0, -3);
        }

        return $shown;
    }

    /** @param array<string, mixed> $result */
    private static function check(array &$result, string $field, mixed $hand, mixed $mine): void
    {
        if ($mine instanceof NoOpinion) {
            $result['no_opinion'][] = $field;

            return;
        }

        if ($mine instanceof Undecided) {
            $result['undecided'][] = [
                'field' => $field,
                'rule' => $mine->label(),
                'literal_agrees' => $mine->literal !== null && ! $mine->literal instanceof NoOpinion && $mine->literal === $hand,
            ];
            // Undecided is no licence for any value: the hand value must be one a reading gives.
            if (! in_array($hand, $mine->values, true)) {
                $result['mismatches'][] = sprintf('%s expected %s, which no reading of %s gives (%s)', $field, self::show($hand), $mine->label(), self::show($mine->values));
            }

            return;
        }

        if ($hand === $mine) {
            $result['agreed']++;

            return;
        }

        $result['mismatches'][] = sprintf('%s expected %s, oracle said %s', $field, self::show($hand), self::show($mine));
    }

    /**
     * A hand list of records, one entry per live record in order, each naming
     * only the fields it asserts: compared field by field with the oracle's
     * record at the same position, as the engine side reads the same list. A
     * hand list may be shorter than the oracle's; an entry the oracle has no
     * record for is a disagreement.
     *
     * @param  array<string, mixed>  $result
     * @param  list<array<string, mixed>>  $hand
     */
    private static function records(array &$result, string $date, array $hand, mixed $mine): void
    {
        foreach ($hand as $i => $fields) {
            $label = $date.' record #'.($i + 1);
            $record = $mine instanceof NoOpinion ? $mine : ($mine[$i] ?? null);
            foreach ($fields as $key => $want) {
                $got = match (true) {
                    $record === null => new NoOpinion('no such record'),
                    $record instanceof NoOpinion => $record,
                    $key === 'check_in', $key === 'check_out' => self::clock($want, $record[$key] ?? null),
                    default => array_key_exists($key, $record) ? $record[$key] : new NoOpinion('not produced'),
                };
                if ($record === null) {
                    $result['mismatches'][] = sprintf('%s %s expected %s, oracle has no such record', $label, $key, self::show($want));

                    continue;
                }
                self::check($result, $label.' '.$key, $want, $got);
            }
        }
    }

    /**
     * @param  array<string, mixed>  $result
     * @param  array<string, mixed>  $hand
     */
    private static function metadata(array &$result, string $date, array $hand, mixed $mine): void
    {
        foreach ($hand as $key => $value) {
            if ($mine instanceof Undecided || $mine instanceof NoOpinion) {
                self::check($result, $date.' metadata.'.$key, $value, $mine);

                continue;
            }
            self::check($result, $date.' metadata.'.$key, $value, $mine[$key] ?? false);
        }
    }

    /**
     * @param  array<string, int>  $buckets
     * @return array<string, int>
     */
    private static function buckets(array $buckets): array
    {
        $buckets = array_filter($buckets, static fn (int $minutes): bool => $minutes !== 0);
        ksort($buckets);

        return $buckets;
    }

    private static function bucketsOf(mixed $mine): mixed
    {
        if ($mine instanceof Undecided) {
            return new Undecided($mine->rules, is_array($mine->literal) ? self::buckets($mine->literal) : $mine->literal);
        }

        return $mine instanceof NoOpinion ? $mine : self::buckets($mine);
    }

    private static function show(mixed $value): string
    {
        return json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: var_export($value, true);
    }
}
