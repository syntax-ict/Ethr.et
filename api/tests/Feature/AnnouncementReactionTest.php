<?php

declare(strict_types=1);

use App\Enums\AnnouncementReaction;
use App\Enums\UserRole;
use App\Models\Announcement;
use App\Models\AnnouncementRead;
use App\Models\ApiKey;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Auth\ImpersonationToken;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/*
 * Reactions (announcement engagement PR 2): one of three words a person
 * leaves on a notice addressed to them, kept on the same row as their read.
 * Counts, never names, and only on the single read.
 */

function reactionUrl(Tenant $tenant, string $path = ''): string
{
    return "http://{$tenant->subdomain}.ethr.test/api/v1/announcements{$path}";
}

function reactionReader(Tenant $tenant, ?Department $department = null, bool $signIn = true): User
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

function reactionNotice(Tenant $tenant, array $state = []): Announcement
{
    return Announcement::factory()->create([
        'tenant_id' => $tenant->id,
        'published_at' => now()->subHour(),
        'allow_reactions' => true,
        ...$state,
    ]);
}

it('sets, changes and clears a reaction on one row per person', function () {
    $tenant = createTenant();
    $notice = reactionNotice($tenant);
    $user = reactionReader($tenant);
    $url = reactionUrl($tenant, "/{$notice->public_id}/reaction");

    test()->putJson($url, ['reaction' => 'thanks'])
        ->assertOk()
        ->assertJsonPath('my_reaction', 'thanks')
        ->assertJsonPath('reactions', ['thanks' => 1, 'helpful' => 0, 'congratulations' => 0]);

    test()->putJson($url, ['reaction' => 'helpful'])
        ->assertOk()
        ->assertJsonPath('my_reaction', 'helpful')
        ->assertJsonPath('reactions', ['thanks' => 0, 'helpful' => 1, 'congratulations' => 0]);

    test()->putJson($url, ['reaction' => 'helpful'])->assertOk()->assertJsonPath('reactions.helpful', 1);

    test()->putJson($url, ['reaction' => null])
        ->assertOk()
        ->assertJsonPath('my_reaction', null)
        ->assertJsonPath('reactions', ['thanks' => 0, 'helpful' => 0, 'congratulations' => 0]);

    expect(AnnouncementRead::query()->where('user_id', $user->id)->where('announcement_id', $notice->id)->count())->toBe(1);
});

it('keeps a reaction on the same row as the read, so a later open does not clear it', function () {
    $tenant = createTenant();
    $notice = reactionNotice($tenant);
    reactionReader($tenant);

    test()->putJson(reactionUrl($tenant, "/{$notice->public_id}/reaction"), ['reaction' => 'congratulations'])->assertOk();
    test()->postJson(reactionUrl($tenant, "/{$notice->public_id}/read"))->assertOk();

    test()->getJson(reactionUrl($tenant, "/{$notice->public_id}"))
        ->assertOk()
        ->assertJsonPath('my_reaction', 'congratulations')
        ->assertJsonPath('reactions.congratulations', 1);
});

it('holds the unique key: a second row for the same person and notice cannot exist', function () {
    $tenant = createTenant();
    $notice = reactionNotice($tenant);
    $user = reactionReader($tenant);
    test()->putJson(reactionUrl($tenant, "/{$notice->public_id}/reaction"), ['reaction' => 'thanks'])->assertOk();

    expect(fn () => DB::table('announcement_reads')->insert([
        'tenant_id' => $tenant->id, 'announcement_id' => $notice->id, 'user_id' => $user->id, 'read_at' => now(),
    ]))->toThrow(UniqueConstraintViolationException::class);
});

it('refuses a reaction when the notice does not take them', function () {
    $tenant = createTenant();
    $notice = reactionNotice($tenant, ['allow_reactions' => false]);
    reactionReader($tenant);

    test()->putJson(reactionUrl($tenant, "/{$notice->public_id}/reaction"), ['reaction' => 'thanks'])
        ->assertStatus(422)->assertJsonValidationErrors(['announcement']);

    expect(AnnouncementRead::query()->count())->toBe(0);
});

it('refuses a reaction from a manager the notice is not addressed to, and writes nothing', function () {
    $tenant = createTenant();
    $sales = Department::factory()->create(['tenant_id' => $tenant->id]);
    $finance = Department::factory()->create(['tenant_id' => $tenant->id]);
    $notice = reactionNotice($tenant, ['target_type' => 'department', 'target_id' => $sales->id]);
    $employee = Employee::factory()->create(['tenant_id' => $tenant->id, 'department_id' => $finance->id]);
    test()->actingAs(createUser(['role' => UserRole::HR_ADMIN, 'employee_id' => $employee->id], $tenant));

    test()->getJson(reactionUrl($tenant, "/{$notice->public_id}"))->assertOk()->assertJsonPath('addressed_to_me', false);
    test()->putJson(reactionUrl($tenant, "/{$notice->public_id}/reaction"), ['reaction' => 'thanks'])
        ->assertStatus(422)->assertJsonValidationErrors(['announcement']);

    expect(AnnouncementRead::query()->count())->toBe(0);
});

it('answers every notice the caller cannot read with the same 404 as show', function (string $case) {
    $tenant = createTenant();
    $reader = reactionReader($tenant, signIn: false);
    $sales = Department::factory()->create(['tenant_id' => $tenant->id]);

    $notice = match ($case) {
        'another organisation' => reactionNotice(createTenant()),
        'draft' => reactionNotice($tenant, ['published_at' => null]),
        'expired' => reactionNotice($tenant, ['expires_at' => now()->subDay()]),
        'outside the audience' => reactionNotice($tenant, ['target_type' => 'department', 'target_id' => $sales->id]),
    };
    test()->actingAs($reader);

    $shown = test()->getJson(reactionUrl($tenant, "/{$notice->public_id}"))->assertNotFound();
    $refused = test()->putJson(reactionUrl($tenant, "/{$notice->public_id}/reaction"), ['reaction' => 'thanks'])->assertNotFound();

    expect($refused->json())->toBe($shown->json());

    // Validation must not run first: a body that would be a 422 on a notice the
    // caller may open is the same 404 here, so the status confirms nothing.
    foreach ([[], ['reaction' => 'nope'], ['reaction' => null]] as $body) {
        $answer = test()->putJson(reactionUrl($tenant, "/{$notice->public_id}/reaction"), $body)->assertNotFound();
        expect($answer->json())->toBe($shown->json());
    }

    expect(AnnouncementRead::withoutGlobalScopes()->count())->toBe(0);
})->with(['another organisation', 'draft', 'expired', 'outside the audience']);

it('refuses a support session and leaves no record', function () {
    $tenant = createTenant();
    $notice = reactionNotice($tenant);
    $operator = createUser(['role' => UserRole::SUPER_ADMIN], createTenant());
    $person = reactionReader($tenant, signIn: false);
    $token = $person->createToken(ImpersonationToken::nameFor($operator->id), ['*', ImpersonationToken::ABILITY], now()->addMinutes(30))
        ->plainTextToken;
    app('auth')->forgetGuards();

    test()->withToken($token)->putJson(reactionUrl($tenant, "/{$notice->public_id}/reaction"), ['reaction' => 'thanks'])
        ->assertForbidden()
        ->assertJsonPath('type', 'https://ethr.et/errors/impersonation-restricted');

    expect(AnnouncementRead::query()->count())->toBe(0);
});

it('refuses every API key, even one that may write', function () {
    $tenant = createTenant();
    $notice = reactionNotice($tenant);
    $owner = createUser(['role' => UserRole::TENANT_ADMIN], $tenant);
    $token = 'ethr_'.str_repeat('c', 40);
    ApiKey::factory()->create([
        'tenant_id' => $tenant->id, 'created_by' => $owner->id,
        'key_hash' => hash('sha256', $token), 'abilities' => ['read', 'write'],
    ]);

    test()->withToken($token)->putJson(reactionUrl($tenant, "/{$notice->public_id}/reaction"), ['reaction' => 'thanks'])->assertForbidden();

    expect(AnnouncementRead::query()->count())->toBe(0);
});

it('rejects a value outside the list and a body with no reaction key', function () {
    $tenant = createTenant();
    $notice = reactionNotice($tenant);
    reactionReader($tenant);
    $url = reactionUrl($tenant, "/{$notice->public_id}/reaction");

    test()->putJson($url, ['reaction' => 'noted'])->assertStatus(422)->assertJsonValidationErrors(['reaction']);
    test()->putJson($url, ['reaction' => '👍'])->assertStatus(422)->assertJsonValidationErrors(['reaction']);
    test()->putJson($url, [])->assertStatus(422)->assertJsonValidationErrors(['reaction']);

    expect(AnnouncementRead::query()->count())->toBe(0)
        ->and(array_map(fn ($c) => $c->value, AnnouncementReaction::cases()))->toBe(['thanks', 'helpful', 'congratulations']);
});

it('shows counts and my reaction on the single read only, never on a list row', function () {
    $tenant = createTenant();
    $notice = reactionNotice($tenant);
    reactionReader($tenant);
    test()->putJson(reactionUrl($tenant, "/{$notice->public_id}/reaction"), ['reaction' => 'helpful'])->assertOk();

    test()->getJson(reactionUrl($tenant, "/{$notice->public_id}"))
        ->assertOk()
        ->assertJsonPath('my_reaction', 'helpful')
        ->assertJsonPath('reactions', ['thanks' => 0, 'helpful' => 1, 'congratulations' => 0])
        ->assertJsonPath('allow_reactions', true);

    $row = test()->getJson(reactionUrl($tenant))->assertOk()->json('data.0');
    expect($row)->not->toHaveKeys(['reactions', 'my_reaction'])
        ->and($row['allow_reactions'])->toBeTrue();
});

it('returns no counts and no own reaction on the single read when the notice takes none', function () {
    $tenant = createTenant();
    $notice = reactionNotice($tenant, ['allow_reactions' => false]);
    reactionReader($tenant);

    $body = test()->getJson(reactionUrl($tenant, "/{$notice->public_id}"))->assertOk()->json();

    expect($body)->not->toHaveKeys(['reactions', 'my_reaction'])
        ->and($body['allow_reactions'])->toBeFalse();

    test()->putJson(reactionUrl($tenant, "/{$notice->public_id}/reaction"), ['reaction' => null])
        ->assertStatus(422)->assertJsonValidationErrors(['announcement']);
});

it('shows a manager the counts but never who reacted', function () {
    $tenant = createTenant();
    $notice = reactionNotice($tenant);
    $one = reactionReader($tenant);
    test()->putJson(reactionUrl($tenant, "/{$notice->public_id}/reaction"), ['reaction' => 'thanks'])->assertOk();
    $admin = createUser(['role' => UserRole::HR_ADMIN], $tenant);
    test()->actingAs($admin);

    $body = test()->getJson(reactionUrl($tenant, "/{$notice->public_id}"))->assertOk()
        ->assertJsonPath('reactions.thanks', 1)
        ->assertJsonPath('my_reaction', null);

    expect(json_encode($body->json()))->not->toContain((string) $one->email);
    test()->getJson(reactionUrl($tenant, "/{$notice->public_id}/readers"))->assertOk()
        ->assertJsonMissingPath('data.0.reaction');
});

it('counts only people inside the current audience', function () {
    $tenant = createTenant();
    $notice = reactionNotice($tenant);
    $stays = reactionReader($tenant, signIn: false);
    $leaves = reactionReader($tenant, signIn: false);
    foreach ([[$stays, 'thanks'], [$leaves, 'thanks']] as [$person, $reaction]) {
        AnnouncementRead::create([
            'tenant_id' => $tenant->id, 'announcement_id' => $notice->id, 'user_id' => $person->id,
            'read_at' => now(), 'reaction' => $reaction,
        ]);
    }
    $leaves->update(['status' => 'inactive']);
    test()->actingAs($stays);

    test()->getJson(reactionUrl($tenant, "/{$notice->public_id}"))
        ->assertOk()
        ->assertJsonPath('reactions.thanks', 1);
});

it('saves whether a notice allows reactions, on by default', function () {
    $tenant = createTenant();
    actingAsUser(['role' => UserRole::HR_ADMIN], $tenant);

    $default = test()->postJson(reactionUrl($tenant), ['title' => 'A', 'body' => 'B'])->assertCreated();
    expect($default->json('data.allow_reactions') ?? $default->json('allow_reactions'))->toBeTrue();

    $off = test()->postJson(reactionUrl($tenant), ['title' => 'C', 'body' => 'D', 'allow_reactions' => false])->assertCreated();
    expect($off->json('data.allow_reactions') ?? $off->json('allow_reactions'))->toBeFalse();
    $id = Announcement::query()->where('title', 'C')->value('public_id');

    test()->putJson(reactionUrl($tenant, "/{$id}"), ['allow_reactions' => true])->assertOk();
    expect(Announcement::query()->where('title', 'C')->value('allow_reactions'))->toBeTrue();
});

it('exposes nothing about reactions on the public news pages', function () {
    $tenant = createTenant();
    $notice = reactionNotice($tenant, ['show_on_landing' => true, 'published_by' => createUser([], $tenant)->id]);
    reactionReader($tenant);
    test()->putJson(reactionUrl($tenant, "/{$notice->public_id}/reaction"), ['reaction' => 'thanks'])->assertOk();
    app('auth')->forgetGuards();
    $this->app['auth']->forgetGuards();

    $base = "http://{$tenant->subdomain}.ethr.test/api/v1/auth/tenant-landing";
    foreach (['/feed', '/news', "/announcements/{$notice->public_id}"] as $path) {
        $body = (string) test()->withHeaders(['Authorization' => ''])->getJson($base.$path)->assertOk()->getContent();
        expect($body)->toContain($notice->title)
            ->and($body)->not->toContain('reaction')
            ->and($body)->not->toContain('allow_reactions');
    }
});
