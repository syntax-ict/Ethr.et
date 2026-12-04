<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Announcement;

use App\Enums\AnnouncementReaction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Announcement\ListAnnouncementReadersRequest;
use App\Http\Requests\Announcement\SetAnnouncementReactionRequest;
use App\Http\Requests\Announcement\StoreAnnouncementRequest;
use App\Http\Requests\Announcement\UpdateAnnouncementRequest;
use App\Http\Resources\AnnouncementReaderResource;
use App\Http\Resources\AnnouncementResource;
use App\Jobs\NotifyAnnouncementAudienceJob;
use App\Models\Announcement;
use App\Models\AnnouncementRead;
use App\Models\AuditLog;
use App\Models\User;
use App\Services\CurrentTenant;
use App\Services\FileStorageService;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class AnnouncementController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        // The publishing view: every announcement whatever its state (drafts,
        // scheduled, archived), newest first, for whoever may manage them.
        // Asked for explicitly so the reading list everyone else gets - and
        // the dashboard card built on it - keeps its rules and its order.
        if ($request->boolean('manage')) {
            Gate::authorize('announcement.manage');

            return AnnouncementResource::collection(
                Announcement::query()
                    ->withMyReads($request->user())
                    ->with(['publisher:id,employee_id,display_name,email', 'publisher.employee:id,name'])
                    ->orderByRaw('published_at IS NULL DESC')
                    ->orderByDesc('published_at')
                    ->orderByDesc('id')
                    ->paginate($request->integer('per_page', 25))
            );
        }

        $query = Announcement::query()
            ->withMyReads($request->user())
            ->with(['publisher:id,employee_id,display_name,email', 'publisher.employee:id,name'])
            ->readableBy($request->user())
            ->readingOrder();

        return AnnouncementResource::collection(
            $query->paginate($request->integer('per_page', 25))
        );
    }

    public function show(Request $request, Announcement $announcement): AnnouncementResource
    {
        // `index()` lists only published, unexpired announcements. Route-model
        // binding applies neither scope, so this action used to hand back any
        // announcement in the tenant to anyone holding its public id — including
        // a draft created with `publish_now: false`, which is the one state that
        // means "not visible yet". The rule is re-run through the same scope
        // rather than restated from the loaded model, so the list and the
        // single-read cannot come to disagree about what "published" means.
        // Managers keep access: `store()` can create a draft and `update()`
        // edits one, so a drafting UI has to be able to read it back.
        $canManage = $request->user()?->hasPermission('announcement.manage') ?? false;

        if (! $canManage && ! $announcement->isReadableBy($request->user())) {
            // The same exception route-model binding raises for an id that
            // resolves to nothing, constructed the same way, so the two produce
            // a byte-identical body. A draft is not a forbidden resource — it is
            // one that does not exist yet from this caller's side — and a
            // distinguishable response would confirm it across that line.
            throw (new ModelNotFoundException)->setModel(Announcement::class, [$announcement->public_id]);
        }

        $announcement->loadMyReads($request->user());
        if ($canManage) {
            $announcement->setAttribute('reach', $announcement->measureReach());
        }
        // Counts on the single read only: a list of any length costs no query
        // per row. Counts, never names, for everyone who may open the notice.
        if ($announcement->allow_reactions) {
            $announcement->setAttribute('reactions', $announcement->countReactions());
        }

        return new AnnouncementResource($announcement->load(['publisher:id,employee_id,display_name,email', 'publisher.employee:id,name']));
    }

    /**
     * The person opened the notice. Idempotent: the first time is kept, so
     * opening it again changes nothing. The same 404 as `show()` for a notice
     * the caller cannot read, whatever the reason.
     */
    public function read(Request $request, Announcement $announcement): JsonResponse
    {
        $user = $this->readerOf($request, $announcement);

        // A manager may open a notice that is not addressed to them; that is
        // not a receipt, so nothing is written.
        if (! $announcement->addresses($user)) {
            return response()->json(['read_at' => null, 'acknowledged_at' => null]);
        }

        return $this->stateOf($this->recordRead($announcement, $user));
    }

    /**
     * The person acknowledges a notice that asks for it. Set once and never
     * moved: a second press answers 200 with the first time. Not a signature,
     * and never called one; it is a record that this person opened this text
     * and said they understood it.
     */
    public function acknowledge(Request $request, Announcement $announcement): JsonResponse
    {
        $user = $this->readerOf($request, $announcement);

        if (! $announcement->requires_acknowledgement) {
            throw ValidationException::withMessages([
                'announcement' => [__('announcements.acknowledgement_not_requested')],
            ]);
        }

        if (! $announcement->addresses($user)) {
            throw ValidationException::withMessages([
                'announcement' => [__('announcements.acknowledgement_not_addressed')],
            ]);
        }

        $row = $this->recordRead($announcement, $user);

        $claimed = AnnouncementRead::query()
            ->whereKey($row->getKey())
            ->whereNull('acknowledged_at')
            ->update(['acknowledged_at' => now()]);

        if ($claimed > 0) {
            AuditLog::record('announcement.acknowledged', $announcement);
        }

        return $this->stateOf($row->refresh());
    }

    /**
     * The person answers a notice with one reaction, changes it, or clears it
     * with null. Written on the same row as the read, so there is one per
     * person. The same 404 as `show()` for a notice the caller cannot read; a
     * manager opens any notice but reacts only to one addressed to them.
     */
    public function react(SetAnnouncementReactionRequest $request, Announcement $announcement): JsonResponse
    {
        $user = $this->readerOf($request, $announcement);

        if (! $announcement->allow_reactions) {
            throw ValidationException::withMessages([
                'announcement' => [__('announcements.reactions_not_allowed')],
            ]);
        }

        if (! $announcement->addresses($user)) {
            throw ValidationException::withMessages([
                'announcement' => [__('announcements.reaction_not_addressed')],
            ]);
        }

        $reaction = $request->validated('reaction');

        $row = $this->recordRead($announcement, $user);
        $row->update(['reaction' => $reaction instanceof AnnouncementReaction ? $reaction->value : $reaction]);

        $counts = $announcement->countReactions();

        return response()->json([
            'my_reaction' => $row->reaction,
            'reactions' => [
                'thanks' => (int) $counts['thanks'],
                'helpful' => (int) $counts['helpful'],
                'congratulations' => (int) $counts['congratulations'],
            ],
        ]);
    }

    /** Who has read and who has acknowledged, for whoever manages announcements. */
    public function readers(ListAnnouncementReadersRequest $request, Announcement $announcement): AnonymousResourceCollection
    {
        Gate::authorize('announcement.manage');

        $state = $request->validated('state');

        // For a notice that asks for an acknowledgement, "pending" is whoever
        // has not given it; for any other, whoever has not opened it.
        $query = Announcement::audienceOf($announcement)
            ->leftJoin('announcement_reads as ar', function ($join) use ($announcement): void {
                $join->on('ar.user_id', '=', 'users.id')
                    ->on('ar.tenant_id', '=', 'users.tenant_id')
                    ->where('ar.announcement_id', '=', $announcement->getKey());
            })
            ->leftJoin('employees as emp', 'emp.id', '=', 'users.employee_id')
            ->select('users.*', 'ar.read_at as read_at', 'ar.acknowledged_at as acknowledged_at')
            ->with(['employee:id,name,department_id', 'employee.department:id,name'])
            ->when($state === 'pending', fn ($q) => $announcement->requires_acknowledgement
                ? $q->whereNull('ar.acknowledged_at')
                : $q->whereNull('ar.read_at'))
            ->when($state === 'read', fn ($q) => $q->whereNotNull('ar.read_at'))
            ->when($state === 'acknowledged', fn ($q) => $q->whereNotNull('ar.acknowledged_at'))
            ->orderBy('emp.name')
            ->orderBy('users.display_name')
            ->orderBy('users.id');

        return AnnouncementReaderResource::collection($query->paginate($request->integer('per_page', 25)));
    }

    /**
     * The caller, once the notice is one they may open: published, not
     * expired, addressed to them. A manager reads and acknowledges only a
     * published notice too, so the draft they are writing is not "read".
     */
    private function readerOf(Request $request, Announcement $announcement): User
    {
        $user = $request->user();

        if (! $user instanceof User || ! $announcement->isReadableBy($user)) {
            // The exception `show()` raises, built the same way, so the body is
            // byte-identical and confirms nothing across the line.
            throw (new ModelNotFoundException)->setModel(Announcement::class, [$announcement->public_id]);
        }

        return $user;
    }

    private function recordRead(Announcement $announcement, User $user): AnnouncementRead
    {
        $keys = ['announcement_id' => $announcement->getKey(), 'user_id' => $user->getKey()];

        try {
            return AnnouncementRead::query()->firstOrCreate($keys, [
                'tenant_id' => $announcement->tenant_id,
                'read_at' => now(),
            ]);
        } catch (UniqueConstraintViolationException) {
            // Two opens at once: the other one won, and its row is the record.
            return AnnouncementRead::query()->where($keys)->firstOrFail();
        }
    }

    private function stateOf(AnnouncementRead $row): JsonResponse
    {
        return response()->json([
            'read_at' => $row->read_at,
            'acknowledged_at' => $row->acknowledged_at,
        ]);
    }

    public function store(StoreAnnouncementRequest $request): JsonResponse
    {
        Gate::authorize('announcement.manage');

        $tenant = app(CurrentTenant::class)->get();
        $user = $request->user();
        $data = $request->validated();
        $target = $request->resolvedTarget();

        // A publication time wins; without one, `publish_now` decides between
        // now and a draft, as it always has.
        $publishedAt = array_key_exists('published_at', $data)
            ? ($data['published_at'] === null ? null : Carbon::parse($data['published_at']))
            : (($data['publish_now'] ?? true) ? now() : null);

        $announcement = Announcement::create([
            'tenant_id' => $tenant->id,
            'title' => $data['title'],
            'body' => $data['body'],
            'category' => $data['category'] ?? null,
            'priority' => $data['priority'] ?? 'normal',
            'target_type' => $target['target_type'] ?? 'all',
            'target_id' => $target['target_id'] ?? null,
            'published_by' => $user->id,
            'published_at' => $publishedAt,
            'expires_at' => $data['expires_at'] ?? null,
            // Only a whole-organisation announcement can be public; the
            // request refuses the other combinations.
            'show_on_landing' => (bool) ($data['show_on_landing'] ?? false),
            'featured' => (bool) ($data['featured'] ?? false),
            'requires_acknowledgement' => (bool) ($data['requires_acknowledgement'] ?? false),
            'allow_reactions' => (bool) ($data['allow_reactions'] ?? true),
        ]);

        AuditLog::record('announcement.created', $announcement);

        self::notifyWhenPublished($announcement);

        return (new AnnouncementResource($announcement))
            ->response()
            ->setStatusCode(201);
    }

    public function update(UpdateAnnouncementRequest $request, Announcement $announcement): AnnouncementResource
    {
        Gate::authorize('announcement.manage');

        $data = $request->validated();
        $target = $request->resolvedTarget();
        if ($target !== null) {
            $data = array_merge($data, $target);
        }

        // Narrowing the audience takes it off the public page as well.
        if (($data['target_type'] ?? $announcement->target_type) !== 'all') {
            $data['show_on_landing'] = false;
        }

        // Once anyone has acknowledged this text, it is the text they
        // acknowledged: it is not changed under them. Everything else stays
        // editable. HR takes the notice down and posts a new one.
        $changesText = (array_key_exists('title', $data) && $data['title'] !== $announcement->title)
            || (array_key_exists('body', $data) && $data['body'] !== $announcement->body);
        if ($changesText && $announcement->hasAcknowledgements()) {
            AuditLog::record('announcement.edit_refused', $announcement);

            throw ValidationException::withMessages([
                array_key_exists('title', $data) && $data['title'] !== $announcement->title ? 'title' : 'body' => [__('announcements.text_locked')],
            ]);
        }

        $wasStatus = $announcement->status();
        $announcement->update($data);

        // Publishing, unpublishing, scheduling and archiving are recorded as
        // what they are, not as an edit, so the audit log answers "who made
        // this public, and when".
        $status = $announcement->status();
        AuditLog::record(
            $status === $wasStatus ? 'announcement.updated' : match ($status) {
                'draft' => 'announcement.unpublished',
                default => "announcement.{$status}",
            },
            $announcement,
        );

        if (array_key_exists('published_at', $data)) {
            self::notifyWhenPublished($announcement);
        }

        return new AnnouncementResource($announcement->loadMyReads($request->user()));
    }

    /**
     * Tell the audience once the announcement is out: now if it is published,
     * at its time if it is scheduled, never for a draft. The job notifies at
     * most once (`notified_at`), so publishing again, rescheduling or
     * unpublishing and republishing does not repeat the message.
     */
    private static function notifyWhenPublished(Announcement $announcement): void
    {
        if ($announcement->published_at === null || $announcement->notified_at !== null) {
            return;
        }

        $job = NotifyAnnouncementAudienceJob::dispatch($announcement->id, $announcement->tenant_id)->onQueue('notifications');
        if ($announcement->published_at->isFuture()) {
            $job->delay($announcement->published_at);
        }
    }

    public function destroy(Announcement $announcement, FileStorageService $storage): JsonResponse
    {
        Gate::authorize('announcement.manage');

        // Deleting would cascade away every acknowledgement, which is the
        // evidence. An archived notice (expiry set to now) keeps it.
        if ($announcement->hasAcknowledgements()) {
            throw ValidationException::withMessages([
                'announcement' => [__('announcements.delete_locked')],
            ]);
        }

        AuditLog::record('announcement.deleted', $announcement);

        $cover = $announcement->coverImage();
        $files = $announcement->attachedFiles();
        $announcement->delete();
        if ($cover !== null) {
            $storage->deleteNewsCover($cover);
        }
        foreach ($files as $file) {
            $storage->delete($file['path']);
        }

        return response()->json(null, 204);
    }
}
