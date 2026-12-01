<?php

declare(strict_types=1);

namespace App\Http\Requests\Shift\Concerns;

use App\Models\Shift;
use Illuminate\Validation\Validator;

/**
 * The shift fields, shared by `StoreShiftRequest` and `UpdateShiftRequest`.
 *
 * The two differ only in whether `name`, `start_time` and `end_time` must be
 * present, so that is the one argument. Scramble evaluates `rules()` at
 * runtime, so returning this array publishes the same contract as spelling it
 * out — `api/openapi.json` and `src/src/api/generated.ts` were regenerated and
 * are byte-identical. Keep explanatory comments off the array keys: Scramble
 * publishes them as OpenAPI descriptions.
 */
trait ShiftRules
{
    private const MIN_SEGMENT_MINUTES = 30;

    /**
     * `end_time` must differ from `start_time`: a shift that ends when it
     * starts has no length (QA 2026-10-13).
     *
     * @param  'required'|'sometimes'  $presence
     * @return array<string, list<string>>
     */
    protected function shiftRules(string $presence): array
    {
        return [
            'name' => [$presence, 'string', 'max:255'],
            'name_am' => ['nullable', 'string', 'max:255'],
            'start_time' => [$presence, 'date_format:H:i'],
            'end_time' => [$presence, 'date_format:H:i', 'different:start_time'],
            'crosses_midnight' => ['boolean'],
            'grace_minutes' => ['integer', 'min:0', 'max:120'],
            'early_departure_minutes' => ['integer', 'min:0', 'max:120'],
            'split_out_time' => ['nullable', 'date_format:H:i'],
            'split_in_time' => ['nullable', 'date_format:H:i'],
            'break_minutes' => ['integer', 'min:0', 'max:180'],
            'working_days' => ['string', 'regex:/^[1-7](,[1-7])*$/'],
            'is_default' => ['boolean'],
            'is_active' => ['boolean'],
        ];
    }

    /**
     * The second segment is judged on the merged result: the saved shift with
     * this request laid over it, so a patch that sends only `end_time` cannot
     * leave a saved segment outside the shift. Both split times or neither;
     * along the shift's own day `start < split_out < split_in < end`, on the
     * clock unrolled from the start so a night shift compares in order; each
     * segment at least `MIN_SEGMENT_MINUTES` long.
     *
     * A hook, not rules: it needs two fields and the saved row, and a hook
     * stays out of the contract Scramble publishes.
     */
    protected function validateSplitSegments(Validator $validator, ?Shift $saved): void
    {
        $validator->after(function (Validator $validator) use ($saved): void {
            $fields = ['start_time', 'end_time', 'split_out_time', 'split_in_time'];
            if ($validator->errors()->hasAny($fields)) {
                return;
            }

            $input = $validator->getData();
            $merged = static function (string $field) use ($input, $saved): ?string {
                $value = array_key_exists($field, $input) ? $input[$field] : $saved?->getAttribute($field);

                return $value === null ? null : substr((string) $value, 0, 5);
            };

            [$start, $end, $out, $in] = array_map($merged, $fields);

            if ($out === null && $in === null) {
                return;
            }

            if ($out === null || $in === null) {
                $validator->errors()->add($out === null ? 'split_out_time' : 'split_in_time', __('shift.split_requires_both'));

                return;
            }

            if ($start === null || $end === null) {
                return;
            }

            $minutes = static fn (string $time): int => (int) substr($time, 0, 2) * 60 + (int) substr($time, 3, 2);
            $along = static fn (string $time): int => ($minutes($time) - $minutes($start) + 1440) % 1440;

            $endAlong = $along($end) === 0 ? 1440 : $along($end);
            $outAlong = $along($out);
            $inAlong = $along($in);

            if ($outAlong <= 0 || $outAlong >= $endAlong) {
                $validator->errors()->add('split_out_time', __('shift.split_out_outside'));
            } elseif ($inAlong <= $outAlong || $inAlong >= $endAlong) {
                $validator->errors()->add('split_in_time', __('shift.split_in_outside'));
            } elseif ($outAlong < self::MIN_SEGMENT_MINUTES) {
                $validator->errors()->add('split_out_time', __('shift.split_segment_short', ['minutes' => self::MIN_SEGMENT_MINUTES]));
            } elseif ($endAlong - $inAlong < self::MIN_SEGMENT_MINUTES) {
                $validator->errors()->add('split_in_time', __('shift.split_segment_short', ['minutes' => self::MIN_SEGMENT_MINUTES]));
            }
        });
    }
}
