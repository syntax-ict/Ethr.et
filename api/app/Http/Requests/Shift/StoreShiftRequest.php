<?php

declare(strict_types=1);

namespace App\Http\Requests\Shift;

use App\Http\Requests\Shift\Concerns\ShiftRules;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class StoreShiftRequest extends FormRequest
{
    use ShiftRules;

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return $this->shiftRules('required');
    }

    public function withValidator(Validator $validator): void
    {
        $this->validateSplitSegments($validator, null);
    }
}
