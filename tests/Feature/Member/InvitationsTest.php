<?php

use App\Models\User;
use App\Modules\Audit\Models\AuditLog;
use App\Modules\Member\Enums\InvitationStatus;
use App\Modules\Member\Models\Invitation;
use App\Modules\Organization\Enums\OrganizationRole;
use App\Modules\Organization\Models\OrganizationMember;
use App\Modules\Organization\Support\PermissionTeam;
use App\Shared\Integrations\Sms\Jobs\SendSmsJob;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;

beforeEach(fn () => Queue::fake());

/** Pulls the invitation token out of the last SMS sent to $phone. */
function invitationTokenFor(string $phone): string
{
    $job = collect(Queue::pushed(SendSmsJob::class))->last(fn (SendSmsJob $job) => $job->message->to === $phone);
    expect($job)->not->toBeNull();
    preg_match('#/invite/([A-Za-z0-9]{48})#', $job->message->text, $match);

    return $match[1];
}

it('invites several numbers by SMS and skips members and repeats', function () {
    [$organization, $owner] = ownedOrganization(['name' => 'Masar Bootcamp']);
    memberOf($organization, OrganizationRole::Student, ['phone' => '+201005550303']);
    Sanctum::actingAs($owner);

    $response = $this->postJson('/api/v1/invitations', [
        'phones' => ['010 5555 0101', '+20 11 5555 0202', '', '01055550101', '01005550303'],
        'role' => 'student',
    ])->assertCreated();

    expect(collect($response->json('data.invited'))->pluck('phone')->all())->toBe(['+201055550101', '+201155550202'])
        ->and($response->json('data.skipped'))->toBe([
            ['phone' => '+201055550101', 'reason' => 'duplicate', 'message' => 'Repeated in the list'],
            ['phone' => '+201005550303', 'reason' => 'already_member', 'message' => 'Already a member'],
        ])
        ->and($response->json('message'))->toBe('2 invitations sent.');

    Queue::assertPushed(SendSmsJob::class, 2);
    $job = collect(Queue::pushed(SendSmsJob::class))->first();
    expect($job->message->text)->toContain('Masar Bootcamp')->toContain('as a student')->toContain(config('app.frontend_url').'/invite/');

    // The token is never stored in plain text.
    $token = invitationTokenFor('+201055550101');
    expect(Invitation::query()->withoutGlobalScopes()->where('token_hash', $token)->orWhere('link_token', $token)->exists())->toBeFalse()
        ->and(AuditLog::query()->withoutGlobalScopes()->where('action', 'member.invited')->count())->toBe(2);
});

it('points at the invalid line when a phone number is wrong', function () {
    [, $owner] = ownedOrganization();
    Sanctum::actingAs($owner);

    $this->postJson('/api/v1/invitations', ['phones' => ['01055550101', '12'], 'role' => 'student'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('phones.1');
});

it('replaces an older pending invitation for the same number', function () {
    [$organization, $owner] = ownedOrganization();
    Sanctum::actingAs($owner);

    $this->postJson('/api/v1/invitations', ['phones' => ['01055550101'], 'role' => 'student'])->assertCreated();
    $oldToken = invitationTokenFor('+201055550101');
    $this->postJson('/api/v1/invitations', ['phones' => ['01055550101'], 'role' => 'mentor'])->assertCreated();

    $this->getJson('/api/v1/invitation-links/'.$oldToken)->assertStatus(410)->assertJsonPath('code', 'invitation_invalid');
    expect(Invitation::query()->withoutGlobalScopes()->where('organization_id', $organization->id)->pluck('status')->map->value->sort()->values()->all())
        ->toBe(['pending', 'revoked']);
});

it('previews a link with a masked phone and tells whether the account exists', function () {
    [, $owner] = ownedOrganization(['name' => 'Masar Bootcamp']);
    Sanctum::actingAs($owner);
    $this->postJson('/api/v1/invitations', ['phones' => ['01055550101'], 'role' => 'mentor'])->assertCreated();

    $this->getJson('/api/v1/invitation-links/'.invitationTokenFor('+201055550101'))
        ->assertOk()
        ->assertJsonPath('data.organization.name', 'Masar Bootcamp')
        ->assertJsonPath('data.role', 'mentor')
        ->assertJsonPath('data.phone', '+20••••••0101')
        ->assertJsonPath('data.has_account', false);
});

it('creates the account on accept, signs the person in and joins them to the organization', function () {
    [$organization, $owner] = ownedOrganization(['name' => 'Masar Bootcamp']);
    Sanctum::actingAs($owner);
    $this->postJson('/api/v1/invitations', ['phones' => ['01055550101'], 'role' => 'mentor'])->assertCreated();
    $token = invitationTokenFor('+201055550101');
    app('auth')->forgetGuards();

    $response = $this->postJson('/api/v1/invitation-links/'.$token.'/accept', [
        'name' => 'Hany Fathy',
        'password' => 'secret-pass-1',
        'password_confirmation' => 'secret-pass-1',
        'device_name' => 'Chrome on Windows',
    ])->assertOk()
        ->assertJsonPath('message', 'Welcome to Masar Bootcamp!')
        ->assertJsonPath('data.user.name', 'Hany Fathy');

    $user = User::query()->where('phone', '+201055550101')->firstOrFail();
    expect($user->phone_verified_at)->not->toBeNull()
        ->and(OrganizationMember::query()->where('user_id', $user->id)->value('organization_id'))->toBe($organization->id)
        ->and(PermissionTeam::run($organization->id, fn () => $user->getRoleNames()->all()))->toBe(['mentor'])
        ->and(Invitation::query()->withoutGlobalScopes()->first()->status)->toBe(InvitationStatus::Accepted);

    // The token works for tenant endpoints right away; the link can't be reused.
    $this->withToken($response->json('data.token'))->getJson('/api/v1/auth/me')->assertOk();
    $this->postJson('/api/v1/invitation-links/'.$token.'/accept', ['name' => 'Xavier', 'password' => 'secret-pass-1', 'password_confirmation' => 'secret-pass-1'])
        ->assertStatus(410);
});

it('requires a name for a new account', function () {
    [, $owner] = ownedOrganization();
    Sanctum::actingAs($owner);
    $this->postJson('/api/v1/invitations', ['phones' => ['01055550101'], 'role' => 'student'])->assertCreated();

    $this->postJson('/api/v1/invitation-links/'.invitationTokenFor('+201055550101').'/accept', ['password' => 'secret-pass-1'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('name');
});

it('adds an existing account after checking its password', function () {
    [$organization, $owner] = ownedOrganization();
    [$other] = ownedOrganization();
    $existing = memberOf($other, OrganizationRole::Student, ['phone' => '+201055550101', 'password' => 'old-password-1']);
    Sanctum::actingAs($owner);
    $this->postJson('/api/v1/invitations', ['phones' => ['01055550101'], 'role' => 'mentor'])->assertCreated();
    $token = invitationTokenFor('+201055550101');

    $this->getJson('/api/v1/invitation-links/'.$token)->assertJsonPath('data.has_account', true);
    $this->postJson('/api/v1/invitation-links/'.$token.'/accept', ['password' => 'wrong-password'])
        ->assertUnprocessable()
        ->assertJsonPath('code', 'invalid_credentials');

    $this->postJson('/api/v1/invitation-links/'.$token.'/accept', ['password' => 'old-password-1'])->assertOk();

    expect(OrganizationMember::query()->where('user_id', $existing->id)->count())->toBe(2)
        ->and(PermissionTeam::run($organization->id, fn () => $existing->fresh()->getRoleNames()->all()))->toBe(['mentor'])
        ->and(PermissionTeam::run($other->id, fn () => $existing->fresh()->getRoleNames()->all()))->toBe(['student']);
});

it('rejects expired, revoked and unknown links', function () {
    [, $owner] = ownedOrganization();
    Sanctum::actingAs($owner);
    $this->postJson('/api/v1/invitations', ['phones' => ['01055550101', '01055550202'], 'role' => 'student'])->assertCreated();
    $expired = invitationTokenFor('+201055550101');
    $revoked = invitationTokenFor('+201055550202');

    Invitation::query()->withoutGlobalScopes()->where('phone', '+201055550101')->update(['expires_at' => now()->subMinute()]);
    $id = Invitation::query()->withoutGlobalScopes()->where('phone', '+201055550202')->value('id');
    $this->deleteJson('/api/v1/invitations/'.$id)->assertOk()->assertJsonPath('data.status', 'revoked');

    foreach ([$expired, $revoked, str_repeat('a', 48)] as $token) {
        $this->getJson('/api/v1/invitation-links/'.$token)->assertStatus(410);
    }
});

it('resends with a new link, at most once a minute', function () {
    [, $owner] = ownedOrganization();
    Sanctum::actingAs($owner);
    $this->postJson('/api/v1/invitations', ['phones' => ['01055550101'], 'role' => 'student'])->assertCreated();
    $first = invitationTokenFor('+201055550101');
    $id = Invitation::query()->withoutGlobalScopes()->value('id');

    $this->postJson('/api/v1/invitations/'.$id.'/resend')->assertStatus(429)->assertJsonPath('code', 'invitation_resend_too_soon');

    $this->travel(61)->seconds();
    $this->postJson('/api/v1/invitations/'.$id.'/resend')->assertOk()->assertJsonPath('data.send_count', 2);

    $this->getJson('/api/v1/invitation-links/'.$first)->assertStatus(410);
    $this->getJson('/api/v1/invitation-links/'.invitationTokenFor('+201055550101'))->assertOk();
});

it('gives member managers the link to copy, only while it works', function () {
    [, $owner] = ownedOrganization();
    Sanctum::actingAs($owner);
    $link = fn (string $phone) => config('app.frontend_url').'/invite/'.invitationTokenFor($phone);
    $listed = fn () => $this->getJson('/api/v1/invitations?filter[search]=01055550101')->assertOk()->json('data.0.link');

    $this->postJson('/api/v1/invitations', ['phones' => ['01055550101'], 'role' => 'student'])
        ->assertCreated()
        ->assertJsonPath('data.invited.0.link', $link('+201055550101'));
    expect($listed())->toBe($link('+201055550101'));

    // A resend replaces the link.
    $this->travel(61)->seconds();
    $id = Invitation::query()->withoutGlobalScopes()->value('id');
    $this->postJson('/api/v1/invitations/'.$id.'/resend')->assertOk()->assertJsonPath('data.link', $link('+201055550101'));

    // Expired, then revoked: nothing to copy, and nothing left in the database.
    $this->travel(8)->days();
    expect($listed())->toBeNull();
    $this->deleteJson('/api/v1/invitations/'.$id)->assertOk()->assertJsonPath('data.link', null);
    expect(Invitation::query()->withoutGlobalScopes()->whereNotNull('link_token')->exists())->toBeFalse();
});

it('lists invitations only for the current organization and only for member managers', function () {
    [$organization, $owner] = ownedOrganization();
    [, $otherOwner] = ownedOrganization();
    Sanctum::actingAs($otherOwner);
    $this->postJson('/api/v1/invitations', ['phones' => ['01055550999'], 'role' => 'student'])->assertCreated();
    $foreignId = Invitation::query()->withoutGlobalScopes()->value('id');

    Sanctum::actingAs($owner);
    $this->postJson('/api/v1/invitations', ['phones' => ['01055550101'], 'role' => 'student'])->assertCreated();

    $this->getJson('/api/v1/invitations?filter[status]=pending')->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.phone', '+201055550101')
        ->assertJsonPath('data.0.invited_by.id', $owner->id);
    $this->deleteJson('/api/v1/invitations/'.$foreignId)->assertNotFound();

    Sanctum::actingAs(memberOf($organization, OrganizationRole::Mentor));
    $this->getJson('/api/v1/invitations')->assertForbidden();
    $this->postJson('/api/v1/invitations', ['phones' => ['01055550111'], 'role' => 'admin'])->assertForbidden();
});
