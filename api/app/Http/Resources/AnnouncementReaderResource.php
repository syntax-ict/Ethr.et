<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Employee;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Carbon;

/**
 * One person in a notice's audience and what they have done with it. The
 * query adds `read_at` and `acknowledged_at` from the reads it joined.
 *
 * @mixin User
 */
class AnnouncementReaderResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $employee = $this->employee;

        $name = trim((string) $this->name);
        $isLoginEmail = $name === (string) $this->email;

        return [
            'public_id' => $this->public_id,
            'name' => ($name === '' || $isLoginEmail) ? null : $name,
            'department' => $employee instanceof Employee ? $employee->department?->name : null,
            'read_at' => Carbon::make($this->getAttribute('read_at')),
            'acknowledged_at' => Carbon::make($this->getAttribute('acknowledged_at')),
        ];
    }
}
