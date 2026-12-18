<?php

use App\Modules\AccessLink\Models\AccessLink;
use App\Modules\Audit\Models\AuditLog;
use App\Modules\Organization\Enums\MemberStatus;
use App\Modules\Organization\Enums\OrganizationRole;
use App\Modules\Organization\Models\OrganizationMember;
use App\Shared\Integrations\Sms\Jobs\SendSmsJob;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    Queue::fake();
    [$this->organization, $this->owner] = ownedOrganization(['name' => 'Masar HQ']);
    Sanctum::actingAs($this->owner);

    $this->workspace = $this->getJson('/api/v1/workspaces')->json('data.0');
    $this->booth = $this->postJson('/api/v1/workspaces/masar-hq/rooms', ['name' => 'Guest booth', 'allow_guests' => true])->json('data');
    $this->studio = $this->postJson('/api/v1/workspaces/masar-hq/rooms', ['name' => 'Studio A'])->json('data');
});

function tokenFrom(string $url): string
{
    return substr($url, strrpos($url, '/') + 1);
}

function guestLink(array $overrides = []): array
{
    return test()->postJson('/api/v1/access-links', [
        'type' => 'guest',
        'workspace_id' => test()->workspace['id'],
        'room_id' => test()->booth['id'],
        'expires_at' => now()->addDays(7)->toIso8601String(),
        'max_uses' => 2,
        ...$overrides,
    ])->assertCreated()->json('data');
}

it('creates a guest link whose token is shown once and stored only as a hash', function () {
    $data = guestLink(['name' => 'Open day', 'permissions' => ['screen_share' => true]]);
    $token = tokenFrom($data['url']);

    expect($token)->toHaveLength(40)
        ->and($data['link']['url'])->toEndWith('/g/'.substr($token, 0, 8).'…')
        ->and($data['link']['url_is_partial'])->toBeTrue()
        ->and($data['link']['permissions'])->toEqual(['microphone' => true, 'camera' => true, 'screen_share' => true, 'chat' => true])
        ->and($data['link']['room']['name'])->toBe('Guest booth');

    $row = AccessLink::query()->findOrFail($data['link']['id']);
    expect($row->token_hash)->toBe(hash('sha256', $token))
        ->and(AccessLink::query()->where('token_hash', $token)->exists())->toBeFalse();

    expect(AuditLog::query()->withoutGlobalScopes()->where('action', 'link.created')->sole()->after)
        ->toMatchArray(['type' => 'guest', 'destination' => 'Guest booth', 'max_uses' => 2]);
});

it('accepts guest links only for rooms that allow guests, with an expiry and a cap', function () {
    $this->postJson('/api/v1/access-links', [
        'type' => 'guest', 'workspace_id' => $this->workspace['id'], 'room_id' => $this->studio['id'],
    ])->assertUnprocessable()->assertJsonValidationErrors(['room_id', 'expires_at', 'max_uses']);
});

it('answers 422 (never a database error) for malformed ids', function () {
    $this->postJson('/api/v1/access-links', ['type' => 'guest', 'workspace_id' => 'nope', 'room_id' => 'nope', 'expires_at' => now()->addDay()->toIso8601String(), 'max_uses' => 1])
        ->assertUnprocessable()->assertJsonValidationErrors(['workspace_id', 'room_id']);
    $this->putJson('/api/v1/workspaces/masar-hq/rooms/studio-a/members', ['user_ids' => ['nope']])
        ->assertUnprocessable()->assertJsonValidationErrors('user_ids.0');
});

it('lets guests join without an account, up to the participant cap', function () {
    $token = tokenFrom(guestLink()['url']);
    auth()->forgetGuards();
    $this->app['auth']->forgetGuards();

    $this->getJson("/api/v1/guest-links/{$token}")
        ->assertOk()
        ->assertJsonPath('data.organization.name', 'Masar HQ')
        ->assertJsonPath('data.room.slug', 'guest-booth')
        ->assertJsonPath('data.spots_left', 2);

    $first = $this->postJson("/api/v1/guest-links/{$token}/join", ['display_name' => 'Visitor One'])
        ->assertCreated()
        ->assertJsonPath('data.guest.status', 'approved')
        ->json('data');
    $this->postJson("/api/v1/guest-links/{$token}/join", ['display_name' => 'Visitor Two'])->assertCreated();
    $this->postJson("/api/v1/guest-links/{$token}/join", ['display_name' => 'Visitor Three'])
        ->assertConflict()->assertJsonPath('code', 'link_full');

    // A guest is never a member and has no user account.
    $this->getJson('/api/v1/guest-session', ['X-Guest-Token' => $first['token']])
        ->assertOk()->assertJsonPath('data.guest.display_name', 'Visitor One');
    $this->getJson('/api/v1/members', ['Authorization' => 'Bearer '.$first['token']])->assertUnauthorized();
    expect(OrganizationMember::query()->where('organization_id', $this->organization->id)->count())->toBe(1);
});

it('holds guests for host approval when the link requires it', function () {
    $data = guestLink(['requires_approval' => true]);
    $token = tokenFrom($data['url']);

    $guest = $this->postJson("/api/v1/guest-links/{$token}/join", ['display_name' => 'Waiting Guest'])
        ->assertCreated()->assertJsonPath('data.guest.status', 'pending')->json('data');

    $this->getJson('/api/v1/access-links')->assertJsonPath('data.0.pending_guests_count', 1);
    $this->getJson("/api/v1/access-links/{$data['link']['id']}/guests")->assertJsonPath('data.0.status', 'pending');

    $this->postJson("/api/v1/access-links/{$data['link']['id']}/guests/{$guest['guest']['id']}/approve")
        ->assertOk()->assertJsonPath('data.status', 'approved');
    $this->postJson("/api/v1/access-links/{$data['link']['id']}/guests/{$guest['guest']['id']}/deny")
        ->assertConflict()->assertJsonPath('code', 'guest_not_pending');

    $this->getJson('/api/v1/guest-session', ['X-Guest-Token' => $guest['token']])->assertJsonPath('data.guest.status', 'approved');
});

it('stops a revoked link and ends its guests\' sessions', function () {
    $data = guestLink();
    $token = tokenFrom($data['url']);
    $guest = $this->postJson("/api/v1/guest-links/{$token}/join", ['display_name' => 'Inside Guest'])->json('data');

    $this->deleteJson("/api/v1/access-links/{$data['link']['id']}", ['reason' => 'Event over'])
        ->assertOk()->assertJsonPath('data.status', 'revoked');
    $this->deleteJson("/api/v1/access-links/{$data['link']['id']}")->assertStatus(410);

    $this->getJson("/api/v1/guest-links/{$token}")->assertStatus(410)->assertJsonPath('code', 'link_unavailable');
    $this->postJson("/api/v1/guest-links/{$token}/join", ['display_name' => 'Late'])->assertStatus(410);
    $this->getJson('/api/v1/guest-session', ['X-Guest-Token' => $guest['token']])->assertStatus(410);

    expect(AuditLog::query()->withoutGlobalScopes()->where('action', 'link.revoked')->sole()->reason)->toBe('Event over');
});

it('signs in the intended member once with a passwordless link, then never again', function () {
    $mentor = memberOf($this->organization, OrganizationRole::Mentor, ['name' => 'Omar Haddad']);

    $data = $this->postJson('/api/v1/access-links', [
        'type' => 'passwordless',
        'workspace_id' => $this->workspace['id'],
        'room_id' => $this->studio['id'],
        'user_id' => $mentor->id,
        'expires_in_minutes' => 15,
        'send_sms' => true,
    ])->assertCreated()->assertJsonPath('data.link.max_uses', 1)->assertJsonPath('data.link.target_user.name', 'Omar Haddad')->json('data');

    Queue::assertPushed(SendSmsJob::class, fn ($job) => $job->message->to === $mentor->phone && str_contains($job->message->text, $data['url']));

    $token = tokenFrom($data['url']);
    $this->postJson("/api/v1/passwordless-links/{$token}/consume")
        ->assertOk()
        ->assertJsonPath('data.user.id', $mentor->id)
        ->assertJsonPath('meta.destination.room.slug', 'studio-a');

    $this->postJson("/api/v1/passwordless-links/{$token}/consume")->assertStatus(410);
    $this->getJson('/api/v1/access-links')->assertJsonPath('data.0.status', 'used');
});

it('rejects an expired passwordless link and one for a suspended member', function () {
    $student = memberOf($this->organization);
    $create = fn () => tokenFrom($this->postJson('/api/v1/access-links', [
        'type' => 'passwordless', 'workspace_id' => $this->workspace['id'], 'user_id' => $student->id, 'expires_in_minutes' => 5,
    ])->assertCreated()->json('data.url'));

    $expired = $create();
    $this->travel(6)->minutes();
    $this->postJson("/api/v1/passwordless-links/{$expired}/consume")->assertStatus(410);

    $suspended = $create();
    OrganizationMember::query()->where('user_id', $student->id)->update(['status' => MemberStatus::Suspended]);
    $this->postJson("/api/v1/passwordless-links/{$suspended}/consume")->assertStatus(410);
});

it('only points members to a private link — it never bypasses sign-in or membership', function () {
    $url = $this->postJson('/api/v1/access-links', ['type' => 'private', 'workspace_id' => $this->workspace['id']])
        ->assertCreated()->assertJsonPath('data.link.url_is_partial', false)->json('data.url');
    $code = tokenFrom($url);

    $this->getJson("/api/v1/private-links/{$code}")->assertOk()->assertJsonPath('data.workspace.slug', 'masar-hq');

    [, $stranger] = ownedOrganization();
    Sanctum::actingAs($stranger);
    $this->getJson("/api/v1/private-links/{$code}")->assertStatus(410);

    auth()->forgetGuards();
    $this->app['auth']->forgetGuards();
    $this->withHeaders(['Authorization' => ''])->getJson("/api/v1/private-links/{$code}")->assertUnauthorized();
});

it('shows stats and is limited to link managers of the same company', function () {
    guestLink();
    $this->postJson('/api/v1/access-links', ['type' => 'private', 'workspace_id' => $this->workspace['id']])->assertCreated();

    $this->getJson('/api/v1/access-links')
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('meta.stats', ['active' => 2, 'guests_this_month' => 0, 'revoked' => 0]);
    $this->getJson('/api/v1/access-links?type=private')->assertJsonCount(1, 'data');

    $linkId = $this->getJson('/api/v1/access-links')->json('data.0.id');

    Sanctum::actingAs(memberOf($this->organization, OrganizationRole::Mentor));
    $this->getJson('/api/v1/access-links')->assertForbidden();

    [, $otherOwner] = ownedOrganization();
    Sanctum::actingAs($otherOwner);
    $this->getJson('/api/v1/access-links')->assertJsonCount(0, 'data');
    $this->deleteJson("/api/v1/access-links/{$linkId}")->assertNotFound();
    $this->postJson('/api/v1/access-links', ['type' => 'private', 'workspace_id' => $this->workspace['id']])
        ->assertUnprocessable()->assertJsonValidationErrors('workspace_id');
});
