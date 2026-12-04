<?php

declare(strict_types=1);

namespace App\Models;

use App\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * That one person opened one notice, and, when it asks for it, acknowledged
 * it. `acknowledged_at` is written once and never moves: it is the record.
 *
 * @property int $announcement_id
 * @property int $user_id
 * @property Carbon $read_at
 * @property Carbon|null $acknowledged_at
 * @property string|null $reaction
 */
class AnnouncementRead extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'tenant_id',
        'announcement_id',
        'user_id',
        'read_at',
        'acknowledged_at',
        'reaction',
    ];

    protected function casts(): array
    {
        return [
            'read_at' => 'datetime',
            'acknowledged_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Announcement, $this> */
    public function announcement(): BelongsTo
    {
        return $this->belongsTo(Announcement::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
