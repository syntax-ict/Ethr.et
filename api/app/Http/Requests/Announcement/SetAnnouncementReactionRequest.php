<?php

declare(strict_types=1);

namespace App\Http\Requests\Announcement;

use App\Enums\AnnouncementReaction;
use App\Models\Announcement;
use App\Models\User;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** One reaction per person to one notice; null takes it back. */
class SetAnnouncementReactionRequest extends FormRequest
{
    public function authorize(): bool
    {
        $announcement = $this->route('announcement');
        $user = $this->user();

        if (! $announcement instanceof Announcement || ! $user instanceof User || ! $announcement->isReadableBy($user)) {
            $id = $announcement instanceof Announcement ? [$announcement->public_id] : [];

            throw (new ModelNotFoundException)->setModel(Announcement::class, $id);
        }

        return true;
    }

    public function rules(): array
    {
        return [
            'reaction' => ['present', 'nullable', Rule::enum(AnnouncementReaction::class)],
        ];
    }
}
