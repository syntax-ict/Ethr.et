<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Shift;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Shift */
class ShiftResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'public_id' => $this->public_id,
            'name' => $this->name,
            'name_am' => $this->name_am,
            'start_time' => $this->start_time,
            'end_time' => $this->end_time,
            'split_out_time' => $this->split_out_time !== null ? substr((string) $this->split_out_time, 0, 5) : null,
            'split_in_time' => $this->split_in_time !== null ? substr((string) $this->split_in_time, 0, 5) : null,
            'crosses_midnight' => $this->crosses_midnight,
            'grace_minutes' => $this->grace_minutes,
            'early_departure_minutes' => $this->early_departure_minutes,
            'break_minutes' => $this->break_minutes,
            'working_days' => $this->working_days,
            'is_default' => $this->is_default,
            'is_active' => $this->is_active,
            'assignments_count' => $this->whenCounted('assignments'),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
