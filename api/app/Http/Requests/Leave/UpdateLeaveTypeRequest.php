<?php

declare(strict_types=1);

namespace App\Http\Requests\Leave;

use App\Enums\AccrualType;
use App\Enums\Gender;
use App\Http\Requests\Leave\Concerns\ValidatesLeaveTypeIntegrity;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Enum;

class UpdateLeaveTypeRequest extends FormRequest
{
    use ValidatesLeaveTypeIntegrity;

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'string', 'max:100'],
            'name_am' => ['sometimes', 'nullable', 'string', 'max:100'],
            'code' => ['sometimes', 'string', 'max:30'],
            'kind' => ['sometimes', 'string', 'in:leave,duty,excused'],
            'default_days' => ['sometimes', 'numeric', 'min:0', 'max:365'],
            'accrual_type' => ['sometimes', new Enum(AccrualType::class)],
            'carry_forward' => ['sometimes', 'boolean'],
            'max_carry_days' => ['sometimes', 'nullable', 'numeric', 'min:0'],
            'seniority_every_years' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:10'],
            'seniority_extra_days' => ['sometimes', 'nullable', 'numeric', 'min:0', 'max:30'],
            'seniority_first_step_after_years' => ['sometimes', 'integer', 'min:0', 'max:1'],
            'requires_approval' => ['sometimes', 'boolean'],
            'requires_attachment' => ['sometimes', 'boolean'],
            'min_notice_days' => ['sometimes', 'integer', 'min:0'],
            'max_consecutive' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'is_paid' => ['sometimes', 'boolean'],
            'is_active' => ['sometimes', 'boolean'],
            'gender_restriction' => ['sometimes', 'nullable', 'string', Rule::enum(Gender::class)],
            'sort_order' => ['sometimes', 'integer', 'min:0'],
        ];
    }
}
