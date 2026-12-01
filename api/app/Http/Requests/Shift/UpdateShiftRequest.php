<?php

declare(strict_types=1);

namespace App\Http\Requests\Shift;

use App\Http\Requests\Shift\Concerns\ShiftRules;
use App\Models\Shift;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class UpdateShiftRequest extends FormRequest
{
    use ShiftRules;

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return $this->shiftRules('sometimes');
    }

    public function withValidator(Validator $validator): void
    {
        $shift = $this->route('shift');

        $this->validateSplitSegments($validator, $shift instanceof Shift ? $shift : null);
    }
}
