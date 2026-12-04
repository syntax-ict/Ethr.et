<?php

declare(strict_types=1);

use App\Enums\UserRole;
use App\Jobs\NotifyAnnouncementAudienceJob;
use App\Models\Announcement;
use App\Models\AnnouncementRead;
use App\Models\ApiKey;
use App\Models\Branch;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Tenant;
use App\Models\User;
use App\Notifications\AnnouncementNotification;
use App\Services\Auth\ImpersonationToken;
use App\Services\CurrentTenant;
use App\Support\ApiKeyAbilities;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

/*
 * Read receipts and acknowledgement (announcement engagement PR 1): that a
 * person opened a notice, that they acknowledged it when it asks for that, and
 * how far it reached. Evidence, so the rules are about what must not move:
 * the first acknowledgement time, the text acknowledged, the record itself.
 */

function ackUrl(Tenant $tenant, string $path): string
{
    return "http://{$tenant->subdomain}.ethr.test/api/v1/announcements{$path}";
}

/** A person with an employee record, signed in. */
function ackReader(Tenant $tenant, ?Department $department = null, bool $signIn = true): User
{
    $employee = Employee::factory()->create([
        'tenant_id' => $tenant->id,
        'department_id' => $department?->id,
    ]);
    $user = createUser(['role' => UserRole::EMPLOYEE, 'employee_id' => $employee->id], $tenant);
    if ($signIn) {
        test()->actingAs($user);
    }

    return $user;
}

function ackNotice(Tenant $tenant, array $state = []): Announcement
{
    return Announcement::factory()->create([
        'tenant_id' => $tenant->id,
        'published_at' => now()->subHour(),
        'requires_acknowledgement' => true,
        ...$state,
    ]);
}

it('records the first open and keeps it when the notice is opened again', function () {
    $tenant = createTenant();
    $notice = ackNotice($tenant);
    $user = ackReader($tenant);

    $first = test()->postJson(ackUrl($tenant, "/{$notice->public_id}/read"))
        ->assertOk()
        ->assertJsonPath('acknowledged_at', null)
        ->json('read_at');
    expect($first)->not->toBeNull();

    $this->travel(5)->minutes();
    test()->postJson(ackUrl($tenant, "/{$notice->public_id}/read"))
        ->assertOk()
        ->assertJsonPath('read_at', $first);

    expect(AnnouncementRead::query()->where('user_id', $user->id)->count())->toBe(1);
});

it('refuses an acknowledgement when the notice does not ask for one', function () {
    $tenant = createTenant();
    $notice = ackNotice($tenant, ['requires_acknowledgement' => false]);
    ackReader($tenant);

    test()->postJson(ackUrl($tenant, "/{$notice->public_id}/acknowledge"))
        ->assertStatus(422)
        ->assertHeader('Content-Type', 'application/problem+json')
        ->assertJsonValidationErrors(['announcement']);

    expect(AnnouncementRead::query()->count())->toBe(0);
});

it('sets the acknowledgement once and answers a second press with the first time', function () {
    $tenant = createTenant();
    $notice = ackNotice($tenant);
    ackReader($tenant);

    $first = test()->postJson(ackUrl($tenant, "/{$notice->public_id}/acknowledge"))
        ->assertOk()
        ->json('acknowledged_at');
    expect($first)->not->toBeNull();

    $this->travel(2)->hours();
    test()->postJson(ackUrl($tenant, "/{$notice->public_id}/acknowledge"))
        ->assertOk()
        ->assertJsonPath('acknowledged_at', $first);

    expect(DB::table('audit_log')->where('action', 'announcement.acknowledged')->count())->toBe(1);

    test()->getJson(ackUrl($tenant, "/{$notice->public_id}"))
        ->assertOk()
        ->assertJsonPath('requires_acknowledgement', true)
        ->assertJsonPath('my_acknowledged_at', $first)
        ->assertJsonMissingPath('reach');
});

it('answers every notice the caller cannot read with the same 404 as show', function (string $case) {
    $tenant = createTenant();
    $reader = ackReader($tenant, signIn: false);
    $sales = Department::factory()->create(['tenant_id' => $tenant->id]);

    $notice = match ($case) {
        'another organisation' => ackNotice(createTenant()),
        'draft' => ackNotice($tenant, ['published_at' => null]),
        'expired' => ackNotice($tenant, ['expires_at' => now()->subDay()]),
        'outside the audience' => ackNotice($tenant, ['target_type' => 'department', 'target_id' => $sales->id]),
    };
    test()->actingAs($reader);

    $shown = test()->getJson(ackUrl($tenant, "/{$notice->public_id}"))->assertNotFound();

    foreach (['read', 'acknowledge'] as $action) {
        $refused = test()->postJson(ackUrl($tenant, "/{$notice->public_id}/{$action}"))->assertNotFound();
        expect($refused->json())->toBe($shown->json());
    }

    expect(AnnouncementRead::withoutGlobalScopes()->count())->toBe(0);
})->with(['another organisation', 'draft', 'expired', 'outside the audience']);

it('does not let a manager acknowledge a draft they are writing', function () {
    $tenant = createTenant();
    actingAsUser(['role' => UserRole::HR_ADMIN], $tenant);
    $draft = ackNotice($tenant, ['published_at' => null]);

    test()->postJson(ackUrl($tenant, "/{$draft->public_id}/acknowledge"))->assertNotFound();
});

/** @return array{0: string, 1: User, 2: User} */
function ackSupportSession(Tenant $tenant): array
{
    $platform = createTenant();
    $operator = createUser(['role' => UserRole::SUPER_ADMIN], $platform);
    $person = ackReader($tenant, signIn: false);
    $token = $person->createToken(ImpersonationToken::nameFor($operator->id), ['*', ImpersonationToken::ABILITY], now()->addMinutes(30))
        ->plainTextToken;
    app('auth')->forgetGuards();

    return [$token, $person, $operator];
}

it('refuses a support session both person-only actions and leaves no record', function (string $action) {
    $tenant = createTenant();
    $notice = ackNotice($tenant);
    [$token, $person] = ackSupportSession($tenant);

    test()->withToken($token)->postJson(ackUrl($tenant, "/{$notice->public_id}/{$action}"))
        ->assertForbidden()
        ->assertJsonPath('type', 'https://ethr.et/errors/impersonation-restricted');

    expect(AnnouncementRead::query()->where('user_id', $person->id)->count())->toBe(0);
})->with(['read', 'acknowledge']);

it('refuses every API key the person-only actions, even one that may write', function (string $action) {
    $tenant = createTenant();
    $notice = ackNotice($tenant);
    $owner = createUser(['role' => UserRole::TENANT_ADMIN], $tenant);
    $token = 'ethr_'.str_repeat('b', 40);
    ApiKey::factory()->create([
        'tenant_id' => $tenant->id, 'created_by' => $owner->id,
        'key_hash' => hash('sha256', $token), 'abilities' => ['read', 'write'],
    ]);

    test()->withToken($token)->postJson(ackUrl($tenant, "/{$notice->public_id}/{$action}"))->assertForbidden();

    expect(AnnouncementRead::query()->count())->toBe(0);
})->with(['read', 'acknowledge']);

it('keeps the reaction route of the next PR person-only too', function () {
    foreach (['read' => 'POST', 'acknowledge' => 'POST', 'reaction' => 'PUT'] as $action => $method) {
        expect(ApiKeyAbilities::sessionOnly(Request::create("/api/v1/announcements/01ABC/{$action}", $method)))->toBeTrue();
    }
    expect(ApiKeyAbilities::sessionOnly(Request::create('/api/v1/announcements/01ABC', 'GET')))->toBeFalse();
});

it('locks the title and the body once anyone has acknowledged, and leaves the rest editable', function () {
    $tenant = createTenant();
    $notice = ackNotice($tenant);
    $reader = ackReader($tenant, signIn: false);
    AnnouncementRead::create([
        'tenant_id' => $tenant->id, 'announcement_id' => $notice->id, 'user_id' => $reader->id,
        'read_at' => now(), 'acknowledged_at' => now(),
    ]);
    actingAsUser(['role' => UserRole::HR_ADMIN], $tenant);

    test()->putJson(ackUrl($tenant, "/{$notice->public_id}"), ['title' => 'A different title'])
        ->assertStatus(422)->assertJsonValidationErrors(['title']);
    test()->putJson(ackUrl($tenant, "/{$notice->public_id}"), ['body' => 'A different body'])
        ->assertStatus(422)->assertJsonValidationErrors(['body']);
    expect(DB::table('audit_log')->where('action', 'announcement.edit_refused')->count())->toBe(2);

    test()->putJson(ackUrl($tenant, "/{$notice->public_id}"), [
        'title' => $notice->title, 'body' => $notice->body, 'priority' => 'urgent', 'featured' => true,
    ])->assertOk()->assertJsonPath('priority', 'urgent');

    expect($notice->fresh()->title)->toBe($notice->title);
});

it('edits the text freely while nobody has acknowledged', function () {
    $tenant = createTenant();
    $notice = ackNotice($tenant);
    $reader = ackReader($tenant, signIn: false);
    AnnouncementRead::create([
        'tenant_id' => $tenant->id, 'announcement_id' => $notice->id, 'user_id' => $reader->id, 'read_at' => now(),
    ]);
    actingAsUser(['role' => UserRole::HR_ADMIN], $tenant);

    test()->putJson(ackUrl($tenant, "/{$notice->public_id}"), ['title' => 'Corrected title'])->assertOk();
});

it('refuses to delete a notice that has been acknowledged, and deletes one that has not', function () {
    $tenant = createTenant();
    $kept = ackNotice($tenant);
    $free = ackNotice($tenant);
    $reader = ackReader($tenant, signIn: false);
    AnnouncementRead::create([
        'tenant_id' => $tenant->id, 'announcement_id' => $kept->id, 'user_id' => $reader->id,
        'read_at' => now(), 'acknowledged_at' => now(),
    ]);
    actingAsUser(['role' => UserRole::HR_ADMIN], $tenant);

    test()->deleteJson(ackUrl($tenant, "/{$kept->public_id}"))
        ->assertStatus(422)->assertJsonValidationErrors(['announcement']);
    expect(AnnouncementRead::query()->count())->toBe(1)
        ->and(Announcement::query()->whereKey($kept->id)->exists())->toBeTrue();

    test()->deleteJson(ackUrl($tenant, "/{$free->public_id}"))->assertNoContent();
});

it('counts reach inside the current audience so read never exceeds it', function () {
    $tenant = createTenant();
    $admin = actingAsUser(['role' => UserRole::HR_ADMIN], $tenant);
    $notice = ackNotice($tenant, ['published_by' => $admin->id]);
    $stays = ackReader($tenant, signIn: false);
    $leaves = ackReader($tenant, signIn: false);
    foreach ([$stays, $leaves] as $person) {
        AnnouncementRead::create([
            'tenant_id' => $tenant->id, 'announcement_id' => $notice->id, 'user_id' => $person->id,
            'read_at' => now(), 'acknowledged_at' => now(),
        ]);
    }
    $leaves->update(['status' => 'inactive']);
    test()->actingAs($admin);

    $reach = test()->getJson(ackUrl($tenant, "/{$notice->public_id}"))->assertOk()->json('reach');

    expect($reach)->toBe(['audience' => 2, 'read' => 1, 'acknowledged' => 1])
        ->and($reach['read'])->toBeLessThanOrEqual($reach['audience']);
});

it('shows reach to a manager only', function () {
    $tenant = createTenant();
    $notice = ackNotice($tenant);
    ackReader($tenant);

    test()->getJson(ackUrl($tenant, "/{$notice->public_id}"))->assertOk()->assertJsonMissingPath('reach');
});

it('lists readers for a manager only, and filters by state', function () {
    $tenant = createTenant();
    $author = createUser(['role' => UserRole::HR_ADMIN], $tenant);
    $notice = ackNotice($tenant, ['published_by' => $author->id]);
    $employee = ackReader($tenant, signIn: false);
    $opened = ackReader($tenant, signIn: false);
    $done = ackReader($tenant, signIn: false);
    AnnouncementRead::create(['tenant_id' => $tenant->id, 'announcement_id' => $notice->id, 'user_id' => $opened->id, 'read_at' => now()]);
    AnnouncementRead::create([
        'tenant_id' => $tenant->id, 'announcement_id' => $notice->id, 'user_id' => $done->id,
        'read_at' => now(), 'acknowledged_at' => now(),
    ]);

    test()->actingAs($employee);
    test()->getJson(ackUrl($tenant, "/{$notice->public_id}/readers"))->assertForbidden();

    test()->actingAs($author);

    $ids = fn (string $state): array => collect(
        test()->getJson(ackUrl($tenant, "/{$notice->public_id}/readers?state={$state}"))->assertOk()->json('data')
    )->pluck('public_id')->sort()->values()->all();

    $sorted = fn (User ...$users): array => collect($users)->pluck('public_id')->sort()->values()->all();

    expect($ids('pending'))->toBe($sorted($employee, $opened, $author))
        ->and($ids('read'))->toBe($sorted($opened, $done))
        ->and($ids('acknowledged'))->toBe($sorted($done));

    $row = test()->getJson(ackUrl($tenant, "/{$notice->public_id}/readers?state=acknowledged"))->json('data.0');
    expect(array_keys($row))->toBe(['public_id', 'name', 'department', 'read_at', 'acknowledged_at']);

    test()->getJson(ackUrl($tenant, "/{$notice->public_id}/readers?state=bogus"))->assertStatus(422);
    test()->getJson(ackUrl($tenant, "/{$notice->public_id}/readers?per_page=500"))
        ->assertOk()
        ->assertJsonPath('meta.per_page', 100);
});

it('calls a person pending only until they open a notice that asks for nothing', function () {
    $tenant = createTenant();
    $notice = ackNotice($tenant, ['requires_acknowledgement' => false]);
    $opened = ackReader($tenant, signIn: false);
    $waiting = ackReader($tenant, signIn: false);
    AnnouncementRead::create(['tenant_id' => $tenant->id, 'announcement_id' => $notice->id, 'user_id' => $opened->id, 'read_at' => now()]);
    actingAsUser(['role' => UserRole::HR_ADMIN], $tenant);

    $pending = collect(test()->getJson(ackUrl($tenant, "/{$notice->public_id}/readers?state=pending"))->json('data'))->pluck('public_id');

    expect($pending)->toContain($waiting->public_id)->not->toContain($opened->public_id);
});

it('reads the list and the readers without a query for each row', function () {
    $tenant = createTenant();
    $admin = actingAsUser(['role' => UserRole::HR_ADMIN], $tenant);
    $notice = ackNotice($tenant);
    $make = function (int $n) use ($tenant, $notice): void {
        for ($i = 0; $i < $n; $i++) {
            $person = ackReader($tenant, signIn: false);
            AnnouncementRead::create(['tenant_id' => $tenant->id, 'announcement_id' => $notice->id, 'user_id' => $person->id, 'read_at' => now()]);
            ackNotice($tenant);
        }
    };
    $count = function () use ($tenant, $notice, $admin): array {
        test()->actingAs($admin);
        DB::flushQueryLog();
        test()->getJson(ackUrl($tenant, ''))->assertOk();
        $list = count(DB::getQueryLog());
        DB::flushQueryLog();
        test()->getJson(ackUrl($tenant, "/{$notice->public_id}/readers"))->assertOk();

        return [$list, count(DB::getQueryLog())];
    };

    $make(3);
    test()->getJson(ackUrl($tenant, ''))->assertOk();
    test()->getJson(ackUrl($tenant, "/{$notice->public_id}/readers"))->assertOk();

    DB::enableQueryLog();
    $few = $count();
    $make(12);
    $many = $count();

    expect($many)->toBe($few);
});

it('shows the reader their own times on the list', function () {
    $tenant = createTenant();
    $notice = ackNotice($tenant);
    $other = ackNotice($tenant);
    ackReader($tenant);
    test()->postJson(ackUrl($tenant, "/{$notice->public_id}/acknowledge"))->assertOk();

    $rows = collect(test()->getJson(ackUrl($tenant, ''))->assertOk()->json('data'))->keyBy('public_id');

    expect($rows[$notice->public_id]['my_acknowledged_at'])->not->toBeNull()
        ->and($rows[$notice->public_id]['my_read_at'])->not->toBeNull()
        ->and($rows[$other->public_id]['my_read_at'])->toBeNull()
        ->and($rows[$other->public_id]['my_acknowledged_at'])->toBeNull();
});

it('saves whether a notice asks for an acknowledgement', function () {
    $tenant = createTenant();
    actingAsUser(['role' => UserRole::HR_ADMIN], $tenant);

    $id = test()->postJson(ackUrl($tenant, ''), [
        'title' => 'New leave rules', 'body' => 'Read them.', 'requires_acknowledgement' => true,
    ])->assertCreated()->assertJsonPath('requires_acknowledgement', true)->json('public_id');

    test()->putJson(ackUrl($tenant, "/{$id}"), ['requires_acknowledgement' => false])
        ->assertOk()->assertJsonPath('requires_acknowledgement', false);
});

it('notifies exactly the audience audienceOf names, and says when an acknowledgement is needed', function () {
    Notification::fake();
    $tenant = createTenant();
    app(CurrentTenant::class)->set($tenant);
    $sales = Department::factory()->create(['tenant_id' => $tenant->id]);
    $inSales = ackReader($tenant, $sales, signIn: false);
    $elsewhere = ackReader($tenant, signIn: false);
    $inactive = ackReader($tenant, $sales, signIn: false);
    $inactive->update(['status' => 'inactive']);
    $notice = ackNotice($tenant, ['target_type' => 'department', 'target_id' => $sales->id]);

    (new NotifyAnnouncementAudienceJob($notice->id, $tenant->id))->handle(app(CurrentTenant::class));

    $audience = Announcement::audienceOf($notice)->pluck('users.id')->all();
    expect($audience)->toBe([$inSales->id]);
    Notification::assertSentTo($inSales, AnnouncementNotification::class, fn ($n) => str_contains($n->toArray($inSales)['message'], $notice->title)
        && $n->toArray($inSales)['requires_acknowledgement'] === true);
    Notification::assertNotSentTo([$elsewhere, $inactive], AnnouncementNotification::class);
});

it('gives audienceOf nobody when no organisation is resolved', function () {
    $tenant = createTenant();
    $notice = ackNotice($tenant);
    ackReader($tenant, signIn: false);
    app()->forgetScopedInstances();

    expect(Announcement::audienceOf($notice)->count())->toBe(0);
});

it('does not take an acknowledgement for a stranger id', function () {
    $tenant = createTenant();
    ackReader($tenant);

    test()->postJson(ackUrl($tenant, '/'.Str::ulid().'/acknowledge'))->assertNotFound();
});

it('does not ask a manager outside the audience of a notice to acknowledge, and records no receipt', function () {
    $tenant = createTenant();
    $sales = Department::factory()->create(['tenant_id' => $tenant->id]);
    $finance = Department::factory()->create(['tenant_id' => $tenant->id]);
    $notice = ackNotice($tenant, ['target_type' => 'department', 'target_id' => $sales->id]);
    $employee = Employee::factory()->create(['tenant_id' => $tenant->id, 'department_id' => $finance->id]);
    $manager = createUser(['role' => UserRole::HR_ADMIN, 'employee_id' => $employee->id], $tenant);
    test()->actingAs($manager);

    test()->getJson(ackUrl($tenant, "/{$notice->public_id}"))->assertOk()->assertJsonPath('addressed_to_me', false);
    test()->postJson(ackUrl($tenant, "/{$notice->public_id}/acknowledge"))
        ->assertStatus(422)->assertJsonValidationErrors(['announcement']);
    test()->postJson(ackUrl($tenant, "/{$notice->public_id}/read"))
        ->assertOk()->assertJsonPath('read_at', null);

    expect(AnnouncementRead::query()->count())->toBe(0);
});

it('lets a manager inside the audience acknowledge', function () {
    $tenant = createTenant();
    $sales = Department::factory()->create(['tenant_id' => $tenant->id]);
    $notice = ackNotice($tenant, ['target_type' => 'department', 'target_id' => $sales->id]);
    $employee = Employee::factory()->create(['tenant_id' => $tenant->id, 'department_id' => $sales->id]);
    test()->actingAs(createUser(['role' => UserRole::HR_ADMIN, 'employee_id' => $employee->id], $tenant));

    test()->getJson(ackUrl($tenant, "/{$notice->public_id}"))->assertOk()->assertJsonPath('addressed_to_me', true);
    test()->postJson(ackUrl($tenant, "/{$notice->public_id}/acknowledge"))->assertOk();
});

it('says a notice is addressed to someone exactly when audienceOf names them', function () {
    $tenant = createTenant();
    app(CurrentTenant::class)->set($tenant);
    $branch = Branch::factory()->create(['tenant_id' => $tenant->id]);
    $sales = Department::factory()->create(['tenant_id' => $tenant->id, 'branch_id' => $branch->id]);
    $other = Department::factory()->create(['tenant_id' => $tenant->id, 'branch_id' => $branch->id]);

    $inSales = Employee::factory()->create(['tenant_id' => $tenant->id, 'department_id' => $sales->id, 'branch_id' => $branch->id]);
    $inOther = Employee::factory()->create(['tenant_id' => $tenant->id, 'department_id' => $other->id, 'branch_id' => null]);
    $users = [
        createUser(['employee_id' => $inSales->id], $tenant),
        createUser(['employee_id' => $inOther->id], $tenant),
        createUser(['employee_id' => Employee::factory()->create(['tenant_id' => $tenant->id, 'department_id' => $sales->id, 'branch_id' => $branch->id])->id, 'status' => 'inactive'], $tenant),
        createUser(['employee_id' => null], $tenant),
    ];

    $notices = [
        ackNotice($tenant),
        ackNotice($tenant, ['target_type' => 'department', 'target_id' => $sales->id]),
        ackNotice($tenant, ['target_type' => 'branch', 'target_id' => $branch->id]),
    ];

    foreach ($notices as $notice) {
        foreach ($users as $user) {
            $fresh = User::query()->find($user->id);
            expect($notice->addresses($fresh))
                ->toBe(Announcement::audienceOf($notice)->whereKey($user->id)->exists());
        }
    }
});
