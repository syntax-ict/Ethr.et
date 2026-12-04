<?php

declare(strict_types=1);

namespace App\Http\Requests\Announcement;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Who a notice reached: one state at a time, a page at a time. */
class ListAnnouncementReadersRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Gate::authorize('announcement.manage') runs in the controller.
        return true;
    }

    public function rules(): array
    {
        return [
            'state' => ['nullable', 'string', Rule::in(['pending', 'read', 'acknowledged'])],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ];
    }
}
