<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\AnnouncementPriority;
use App\Enums\AnnouncementReaction;
use App\Traits\BelongsToTenant;
use App\Traits\HasPublicId;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property string $public_id
 * @property string $title
 * @property string $body
 * @property string|null $category
 * @property string $priority
 * @property string $target_type
 * @property Carbon|null $published_at
 * @property Carbon|null $notified_at
 * @property Carbon|null $expires_at
 * @property bool $show_on_landing
 * @property bool $featured
 * @property bool $requires_acknowledgement
 * @property bool $allow_reactions
 * @property array<string, mixed>|null $cover
 * @property array<int, mixed>|null $attachments
 */
class Announcement extends Model
{
    use BelongsToTenant, HasFactory, HasPublicId;

    /** How many stories the public news page lists at a time. */
    public const NEWS_PER_PAGE = 9;

    /** How many documents a story may carry. */
    public const ATTACHMENTS_MAX = 3;

    protected $fillable = [
        'tenant_id',
        'title',
        'body',
        'category',
        'priority',
        'target_type',
        'target_id',
        'published_by',
        'published_at',
        'notified_at',
        'expires_at',
        'show_on_landing',
        'featured',
        'requires_acknowledgement',
        'allow_reactions',
    ];

    protected function casts(): array
    {
        return [
            'published_at' => 'datetime',
            'notified_at' => 'datetime',
            'expires_at' => 'datetime',
            'target_id' => 'integer',
            'show_on_landing' => 'boolean',
            'featured' => 'boolean',
            'requires_acknowledgement' => 'boolean',
            'allow_reactions' => 'boolean',
            'cover' => 'array',
            'attachments' => 'array',
        ];
    }

    /**
     * The story's stored cover photo, or null when it has none or the entry is
     * not well formed. Read as `Tenant::brandAsset()` reads its own: a value
     * edited by hand must not put a half entry on a public page.
     *
     * @return array{path: string, version: string, width: int, height: int, variants: array<int, string>}|null
     */
    public function coverImage(): ?array
    {
        $cover = $this->cover;

        if (! is_array($cover)
            || ! is_string($cover['path'] ?? null)
            || ! is_string($cover['version'] ?? null)
            || ! is_int($cover['width'] ?? null)
            || ! is_int($cover['height'] ?? null)) {
            return null;
        }
        $cover['variants'] = is_array($cover['variants'] ?? null) ? $cover['variants'] : [];

        /** @var array{path: string, version: string, width: int, height: int, variants: array<int, string>} $cover */
        return $cover;
    }

    /**
     * The story's documents, in the order they were attached, each only when
     * its entry is well formed. Read as `coverImage()` reads the cover.
     *
     * @return list<array{id: string, name: string, size: int, path: string}>
     */
    public function attachedFiles(): array
    {
        $files = [];
        foreach (is_array($this->attachments) ? $this->attachments : [] as $file) {
            if (is_array($file)
                && is_string($file['id'] ?? null)
                && is_string($file['name'] ?? null)
                && is_int($file['size'] ?? null)
                && is_string($file['path'] ?? null)) {
                $files[] = ['id' => $file['id'], 'name' => $file['name'], 'size' => $file['size'], 'path' => $file['path']];
            }
        }

        return $files;
    }

    /**
     * One of the story's documents by its id, or null.
     *
     * @return array{id: string, name: string, size: int, path: string}|null
     */
    public function attachedFile(string $id): ?array
    {
        foreach ($this->attachedFiles() as $file) {
            if ($file['id'] === $id) {
                return $file;
            }
        }

        return null;
    }

    /**
     * The documents as a page lists them: id, name and size, and, when the
     * organisation's public id is given, the public address each downloads
     * from (only a public story's documents answer there).
     *
     * @return list<array{id: string, name: string, size: int, url: string|null}>
     */
    public function attachmentsPresented(?string $tenantPublicId = null): array
    {
        // The size is cast where it is returned below: Scramble types values
        // read from the stored JSON as strings otherwise.
        $files = [];
        foreach ($this->attachedFiles() as $file) {
            $files[] = [
                'id' => $file['id'],
                'name' => $file['name'],
                'size' => (int) $file['size'],
                'url' => $tenantPublicId === null
                    ? null
                    : route('organisation.news-file', [$tenantPublicId, $this->public_id, $file['id']], absolute: false),
            ];
        }

        return $files;
    }

    /**
     * The cover as a page draws it: the full image, a `srcset` over its
     * narrower copies, and its size, so the space it takes is reserved before
     * it loads. Relative, same-origin URLs, like the organisation's own cover.
     *
     * @return array{url: string, srcset: string, width: int, height: int}|null
     */
    public function coverPresented(string $tenantPublicId): ?array
    {
        $cover = $this->coverImage();
        if ($cover === null) {
            return null;
        }

        // The size is cast where it is returned below: Scramble types values
        // read from the stored JSON as strings otherwise.
        $url = fn (string $size): string => route('organisation.news-cover', [$tenantPublicId, $this->public_id, $size, $cover['version']], absolute: false);
        $srcset = [];
        foreach (array_keys($cover['variants']) as $width) {
            $srcset[] = $url('cover-'.$width).' '.$width.'w';
        }
        $srcset[] = $url('cover').' '.$cover['width'].'w';

        return [
            'url' => $url('cover'),
            'srcset' => implode(', ', $srcset),
            'width' => (int) $cover['width'],
            'height' => (int) $cover['height'],
        ];
    }

    /**
     * Where the announcement stands, from its two dates: a draft has no
     * publication date, a scheduled one has a future one, an archived one has
     * passed its expiry. The public page shows only `published`.
     */
    public function status(): string
    {
        if ($this->published_at === null) {
            return 'draft';
        }
        if ($this->expires_at !== null && $this->expires_at->isPast()) {
            return 'archived';
        }

        return $this->published_at->isFuture() ? 'scheduled' : 'published';
    }

    /**
     * What the organisation's public website may show: published, not yet
     * expired, marked for the public by its author, and addressed to the whole
     * organisation. One definition, read by the feed, the news list, a single
     * article, the server-rendered page head and the sitemap, so none of them
     * can come to disagree about what is public.
     *
     * @param  Builder<Announcement>  $query
     * @return Builder<Announcement>
     */
    public function scopePubliclyListed(Builder $query): Builder
    {
        return $query->published()
            ->notExpired()
            ->where('show_on_landing', true)
            ->where('target_type', 'all');
    }

    /**
     * The order the public news page lists stories in, and the one place it
     * is written: featured first, then urgent, important, normal and low, then newest. The
     * feed, the news list, a story's related stories and the server-rendered
     * head of the news page all read through this, so the list a crawler is
     * given is the list a visitor sees.
     *
     * @param  Builder<Announcement>  $query
     * @return Builder<Announcement>
     */
    public function scopeNewsOrder(Builder $query): Builder
    {
        return $query
            ->orderByDesc('featured')
            ->orderByRaw(self::priorityRank())
            ->orderByDesc('published_at')
            ->orderByDesc('id');
    }

    /**
     * The order the signed-in list reads in: urgent first, then high, normal
     * and low, newest within each. The same rank the public order uses.
     *
     * @param  Builder<Announcement>  $query
     * @return Builder<Announcement>
     */
    public function scopeReadingOrder(Builder $query): Builder
    {
        return $query
            ->orderByRaw(self::priorityRank())
            ->orderByDesc('published_at');
    }

    /**
     * Where a priority sorts, as SQL, 1 first. The one place the rank is
     * written; a stored value outside the list sorts last.
     */
    private static function priorityRank(): string
    {
        $when = '';
        foreach (AnnouncementPriority::cases() as $priority) {
            $when .= " WHEN '{$priority->value}' THEN {$priority->rank()}";
        }

        return 'CASE priority'.$when.' ELSE '.(count(AnnouncementPriority::cases()) + 1).' END';
    }

    /** @return HasMany<AnnouncementRead, $this> */
    public function reads(): HasMany
    {
        return $this->hasMany(AnnouncementRead::class);
    }

    /**
     * The people this notice is addressed to: the active users of the
     * organisation, narrowed to a department or a branch when the notice names
     * one. The one definition behind who is notified and the "Y" in "read by X
     * of Y", so the two cannot come to disagree.
     *
     * It runs under the tenant scope, on the organisation in context, so a
     * caller with none resolved gets nobody. Targeting joins through
     * employees, so a user with no employee record (an HR-only login) is in an
     * "all" audience and never in a department or branch one, which is right:
     * they are not in that department.
     *
     * @return Builder<User>
     */
    public static function audienceOf(self $announcement): Builder
    {
        $query = User::query()
            ->where('users.tenant_id', $announcement->tenant_id)
            ->where('users.status', 'active');

        return match ($announcement->target_type) {
            'department' => $query->whereHas(
                'employee',
                fn ($q) => $q->where('department_id', $announcement->target_id)
            ),
            'branch' => $query->whereHas(
                'employee',
                fn ($q) => $q->where('branch_id', $announcement->target_id)
            ),
            default => $query,
        };
    }

    /**
     * Whether this notice is addressed to the person: the user-side twin of
     * `audienceOf()`, one rule read from both ends (a test pins them against
     * each other). A manager may read every notice, but is asked to
     * acknowledge, and counted as read, only on one addressed to them.
     */
    public function addresses(User $user): bool
    {
        if ($user->status !== 'active' || (int) $user->tenant_id !== (int) $this->tenant_id) {
            return false;
        }

        $employee = $user->loadMissing('employee')->employee;

        return match ($this->target_type) {
            'department' => $employee?->department_id !== null && (int) $employee->department_id === (int) $this->target_id,
            'branch' => $employee?->branch_id !== null && (int) $employee->branch_id === (int) $this->target_id,
            default => true,
        };
    }

    /**
     * The signed-in reader's own read and acknowledgement times as two extra
     * columns, from subqueries on the one list query, so a list of any length
     * costs no query per row.
     *
     * @param  Builder<Announcement>  $query
     * @return Builder<Announcement>
     */
    public function scopeWithMyReads(Builder $query, User $user): Builder
    {
        if ($query->getQuery()->columns === null) {
            $query->select('announcements.*');
        }

        $mine = fn (string $column) => AnnouncementRead::query()
            ->select($column)
            ->whereColumn('announcement_reads.announcement_id', 'announcements.id')
            ->where('announcement_reads.user_id', $user->id)
            ->limit(1);

        return $query->addSelect([
            'my_read_at' => $mine('read_at'),
            'my_acknowledged_at' => $mine('acknowledged_at'),
        ]);
    }

    /** Loads the reader's own times onto this notice, in one query, as the list does. */
    public function loadMyReads(User $user): self
    {
        /** @var AnnouncementRead|null $mine */
        $mine = $this->reads()->where('user_id', $user->id)->first();
        $this->setAttribute('my_read_at', $mine?->read_at);
        $this->setAttribute('my_acknowledged_at', $mine?->acknowledged_at);
        $this->setAttribute('my_reaction', $mine?->reaction);

        return $this;
    }

    /**
     * How many people chose each reaction, counted inside the current audience
     * as `measureReach()` counts, so someone who has since left it is not
     * included. One grouped query; no names.
     *
     * @return array{thanks: int, helpful: int, congratulations: int}
     */
    public function countReactions(): array
    {
        $audience = self::audienceOf($this)->select('users.id');

        /** @var array<string, int|string> $counted */
        $counted = $this->reads()
            ->whereIn('user_id', $audience)
            ->whereNotNull('reaction')
            ->selectRaw('reaction, count(*) as n')
            ->groupBy('reaction')
            ->pluck('n', 'reaction')
            ->all();

        return [
            AnnouncementReaction::THANKS->value => (int) ($counted[AnnouncementReaction::THANKS->value] ?? 0),
            AnnouncementReaction::HELPFUL->value => (int) ($counted[AnnouncementReaction::HELPFUL->value] ?? 0),
            AnnouncementReaction::CONGRATULATIONS->value => (int) ($counted[AnnouncementReaction::CONGRATULATIONS->value] ?? 0),
        ];
    }

    /**
     * How far the notice has reached, counted inside the current audience so
     * "read" can never exceed it: someone who has since left it keeps their
     * record but is not counted.
     *
     * @return array{audience: int, read: int, acknowledged: int}
     */
    public function measureReach(): array
    {
        $audience = self::audienceOf($this)->select('users.id');
        $reads = fn () => $this->reads()->whereIn('user_id', $audience);

        return [
            'audience' => self::audienceOf($this)->count(),
            'read' => $reads()->count(),
            'acknowledged' => $reads()->whereNotNull('acknowledged_at')->count(),
        ];
    }

    /** Whether anyone has acknowledged this notice, which locks its text. */
    public function hasAcknowledgements(): bool
    {
        return $this->reads()->whereNotNull('acknowledged_at')->exists();
    }

    public function publisher(): BelongsTo
    {
        return $this->belongsTo(User::class, 'published_by');
    }

    public function scopePublished($query)
    {
        return $query->whereNotNull('published_at')
            ->where('published_at', '<=', now());
    }

    /**
     * Who may read an announcement. Managers see every one, since they author
     * and edit them; everyone else sees those for the whole tenant plus those
     * aimed at their own department or branch. NotifyAnnouncementAudienceJob
     * already honoured the target, but the list and the single read did not,
     * so a department-only announcement was readable by the whole tenant.
     *
     * @param  Builder<Announcement>  $query
     * @return Builder<Announcement>
     */
    public function scopeVisibleTo(Builder $query, ?User $user): Builder
    {
        if ($user?->hasPermission('announcement.manage')) {
            return $query;
        }

        $employee = $user?->employee;

        return $query->where(function (Builder $q) use ($employee): void {
            $q->where('target_type', 'all');

            if ($employee?->department_id !== null) {
                $q->orWhere(fn (Builder $q) => $q->where('target_type', 'department')
                    ->where('target_id', $employee->department_id));
            }

            if ($employee?->branch_id !== null) {
                $q->orWhere(fn (Builder $q) => $q->where('target_type', 'branch')
                    ->where('target_id', $employee->branch_id));
            }
        });
    }

    /**
     * What a signed-in reader may open: published, not expired, and addressed
     * to them. The one definition behind the reading list, the single read and
     * a document download, so none of them can come to disagree.
     *
     * @param  Builder<Announcement>  $query
     * @return Builder<Announcement>
     */
    public function scopeReadableBy(Builder $query, ?User $user): Builder
    {
        return $query->published()->notExpired()->visibleTo($user);
    }

    /** Whether this story is one the reader's list would show them. */
    public function isReadableBy(?User $user): bool
    {
        return self::query()->readableBy($user)->whereKey($this->getKey())->exists();
    }

    public function scopeNotExpired($query)
    {
        return $query->where(function ($q) {
            $q->whereNull('expires_at')
                ->orWhere('expires_at', '>', now());
        });
    }
}
