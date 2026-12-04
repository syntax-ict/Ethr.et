<?php

declare(strict_types=1);

namespace App\Http\Requests\Announcement;

use App\Enums\AnnouncementReaction;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** One reaction per person to one notice; null takes it back. */
class SetAnnouncementReactionRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Who may react is decided in the controller, through the same rule
        // that decides who may open the notice.
        return true;
    }

    public function rules(): array
    {
        return [
            'reaction' => ['present', 'nullable', Rule::enum(AnnouncementReaction::class)],
        ];
    }
}
