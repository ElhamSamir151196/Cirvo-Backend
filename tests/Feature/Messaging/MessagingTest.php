<?php

use App\Modules\Audit\Models\AuditLog;
use App\Modules\Member\Models\Team;
use App\Modules\Messaging\Broadcasting\ConversationChannel;
use App\Modules\Messaging\Events\ConversationStarted;
use App\Modules\Messaging\Events\MessageBroadcast;
use App\Modules\Messaging\Models\Message;
use App\Modules\Organization\Enums\MemberStatus;
use App\Modules\Organization\Enums\OrganizationRole;
use App\Modules\Organization\Models\OrganizationMember;
use App\Shared\Tenancy\TenantContext;
use Illuminate\Support\Facades\Event;
use Laravel\Sanctum\Sanctum;

/**
 * Acme: Mona (admin), Omar (mentor, Frontend), Layla (student, Frontend), Karim (student, Backend).
 */
beforeEach(function () {
    [$this->organization, $this->mona] = ownedOrganization(['name' => 'Acme']);
    $this->mona->update(['name' => 'Mona']);
    $this->omar = memberOf($this->organization, OrganizationRole::Mentor, ['name' => 'Omar', 'phone' => '+201000000001']);
    $this->layla = memberOf($this->organization, OrganizationRole::Student, ['name' => 'Layla']);
    $this->karim = memberOf($this->organization, OrganizationRole::Student, ['name' => 'Karim']);

    [$frontend, $backend] = app(TenantContext::class)->runAs($this->organization->id, fn () => [
        Team::query()->create(['name' => 'Frontend']),
        Team::query()->create(['name' => 'Backend']),
    ]);
    OrganizationMember::query()->withoutGlobalScopes()->whereIn('user_id', [$this->omar->id, $this->layla->id])->update(['team_id' => $frontend->id]);
    OrganizationMember::query()->withoutGlobalScopes()->where('user_id', $this->karim->id)->update(['team_id' => $backend->id]);

    $this->travel(1)->minutes();
    Sanctum::actingAs($this->mona);
});

function channelNames(string $who = 'channel'): array
{
    return collect(test()->getJson('/api/v1/messages/conversations')->assertOk()->json('data'))
        ->where('kind', $who)->pluck('name')->all();
}

function conversationNamed(string $name): array
{
    return collect(test()->getJson('/api/v1/messages/conversations')->json('data'))->firstWhere('name', $name);
}

it('creates #general on first use and shows each member the channels of their role and team', function () {
    expect(channelNames())->toBe(['general']);

    $this->postJson('/api/v1/messages/channels', ['name' => '#Frontend', 'audience' => 'everyone', 'team' => 'frontend'])
        ->assertCreated()->assertJsonPath('data.name', 'Frontend')->assertJsonPath('data.slug', 'frontend');
    $this->postJson('/api/v1/messages/channels', ['name' => 'Mentors', 'audience' => 'mentors'])->assertCreated();
    $this->postJson('/api/v1/messages/channels', ['name' => 'Mentors', 'audience' => 'everyone'])->assertUnprocessable()->assertJsonValidationErrors('name');
    $this->postJson('/api/v1/messages/channels', ['name' => 'Ops', 'audience' => 'admins'])->assertUnprocessable()->assertJsonValidationErrors('audience');

    expect(channelNames())->toBe(['general', 'Frontend', 'Mentors']);

    Sanctum::actingAs($this->omar);
    expect(channelNames())->toBe(['general', 'Frontend', 'Mentors']);
    $this->postJson('/api/v1/messages/channels', ['name' => 'Mine', 'audience' => 'everyone'])->assertForbidden();

    Sanctum::actingAs($this->layla);
    expect(channelNames())->toBe(['general', 'Frontend']);

    Sanctum::actingAs($this->karim);
    expect(channelNames())->toBe(['general']);
});

it('sends messages in order, counts unread for the others and marks them read', function () {
    Event::fake([MessageBroadcast::class, ConversationStarted::class]);
    $general = conversationNamed('general');

    $this->postJson("/api/v1/messages/conversations/{$general['id']}/messages", ['body' => '  Studio A is open for the standup.  ', 'client_id' => 'c-1'])
        ->assertCreated()
        ->assertJsonPath('data.seq', 1)
        ->assertJsonPath('data.body', 'Studio A is open for the standup.')
        ->assertJsonPath('data.author.name', 'Mona');
    // A retry with the same client id doesn't send twice.
    $this->postJson("/api/v1/messages/conversations/{$general['id']}/messages", ['body' => 'Studio A is open for the standup.', 'client_id' => 'c-1'])
        ->assertOk()->assertJsonPath('data.seq', 1);
    $this->postJson("/api/v1/messages/conversations/{$general['id']}/messages", ['body' => ''])->assertUnprocessable()->assertJsonValidationErrors('body');

    Sanctum::actingAs($this->layla);
    $this->postJson("/api/v1/messages/conversations/{$general['id']}/messages", ['body' => 'On my way'])->assertCreated()->assertJsonPath('data.seq', 2);

    Event::assertDispatchedTimes(MessageBroadcast::class, 2);
    Event::assertDispatched(MessageBroadcast::class, fn (MessageBroadcast $event) => $event->broadcastOn()[0]->name === "private-conversations.{$general['id']}"
        && $event->broadcastAs() === 'message.sent' && $event->message['body'] === 'On my way');

    // Sending marks the conversation read for the sender.
    expect(conversationNamed('general'))->toMatchArray(['unread_count' => 0, 'last_seq' => 2, 'last_read_seq' => 2]);
    Sanctum::actingAs($this->karim);
    expect(conversationNamed('general'))->toMatchArray(['unread_count' => 2, 'last_read_seq' => 0]);

    Sanctum::actingAs($this->omar);
    $this->getJson('/api/v1/messages/unread')->assertJsonPath('data.unread_total', 2);
    $this->getJson("/api/v1/messages/conversations/{$general['id']}/messages")
        ->assertOk()->assertJsonCount(2, 'data')->assertJsonPath('data.1.body', 'On my way')->assertJsonPath('meta.has_more', false);
    $this->postJson("/api/v1/messages/conversations/{$general['id']}/read", ['seq' => 1])->assertJsonPath('data.last_read_seq', 1);
    $this->getJson('/api/v1/messages/unread')->assertJsonPath('data.unread_total', 1);
    $this->postJson("/api/v1/messages/conversations/{$general['id']}/read")->assertJsonPath('data.last_read_seq', 2);
    expect(conversationNamed('general')['unread_count'])->toBe(0);
});

it('pages older messages backwards', function () {
    $general = conversationNamed('general');
    foreach (range(1, 5) as $index) {
        $this->postJson("/api/v1/messages/conversations/{$general['id']}/messages", ['body' => "Message {$index}"])->assertCreated();
    }

    $latest = $this->getJson("/api/v1/messages/conversations/{$general['id']}/messages?limit=2")->assertJsonPath('meta.has_more', true)->json('data');
    expect(array_column($latest, 'seq'))->toBe([4, 5]);

    $older = $this->getJson("/api/v1/messages/conversations/{$general['id']}/messages?limit=3&before=4")->assertJsonPath('meta.has_more', false)->json('data');
    expect(array_column($older, 'body'))->toBe(['Message 1', 'Message 2', 'Message 3']);
});

it('opens one direct conversation per pair, only for its two members', function () {
    Event::fake([MessageBroadcast::class, ConversationStarted::class]);
    Sanctum::actingAs($this->layla);

    $people = $this->getJson('/api/v1/messages/people?search=om')->assertOk()->json('data');
    expect($people)->toBe([['id' => $this->omar->id, 'name' => 'Omar', 'role' => 'mentor', 'team' => 'Frontend']]);

    $direct = $this->postJson('/api/v1/messages/direct', ['user_id' => $this->omar->id])
        ->assertOk()->assertJsonPath('data.kind', 'direct')->assertJsonPath('data.name', 'Omar')->json('data');
    expect($this->postJson('/api/v1/messages/direct', ['user_id' => $this->omar->id])->json('data.id'))->toBe($direct['id']);
    $this->postJson('/api/v1/messages/direct', ['user_id' => $this->layla->id])->assertUnprocessable()->assertJsonPath('code', 'recipient_unavailable');

    $this->postJson("/api/v1/messages/conversations/{$direct['id']}/messages", ['body' => 'Can I come by after the session?'])->assertCreated();
    $this->postJson("/api/v1/messages/conversations/{$direct['id']}/messages", ['body' => 'About the homework'])->assertCreated();
    Event::assertDispatchedTimes(ConversationStarted::class, 1);
    Event::assertDispatched(ConversationStarted::class, fn (ConversationStarted $event) => $event->broadcastOn()[0]->name === "private-users.{$this->omar->id}");

    Sanctum::actingAs($this->omar);
    expect(conversationNamed('Layla'))->toMatchArray(['kind' => 'direct', 'unread_count' => 2, 'other' => ['id' => $this->layla->id, 'name' => 'Layla']]);

    Sanctum::actingAs($this->karim);
    expect(channelNames('direct'))->toBe([]);
    $this->getJson("/api/v1/messages/conversations/{$direct['id']}/messages")->assertNotFound();
    $this->postJson("/api/v1/messages/conversations/{$direct['id']}/messages", ['body' => 'Hi'])->assertNotFound();

    // Suspended members can't be written to.
    OrganizationMember::query()->withoutGlobalScopes()->where('user_id', $this->layla->id)->update(['status' => MemberStatus::Suspended]);
    $this->postJson('/api/v1/messages/direct', ['user_id' => $this->layla->id])->assertUnprocessable();
});

it('lets authors edit for 15 minutes and delete, and moderators remove with an audit entry', function () {
    $general = conversationNamed('general');
    Sanctum::actingAs($this->layla);
    $message = $this->postJson("/api/v1/messages/conversations/{$general['id']}/messages", ['body' => 'Hello evryone'])->json('data');

    $this->patchJson("/api/v1/messages/{$message['id']}", ['body' => 'Hello everyone'])
        ->assertOk()->assertJsonPath('data.body', 'Hello everyone')->assertJsonPath('data.edited_at', fn ($value) => $value !== null);

    Sanctum::actingAs($this->karim);
    $this->patchJson("/api/v1/messages/{$message['id']}", ['body' => 'Hacked'])->assertForbidden()->assertJsonPath('code', 'message_not_editable');
    $this->deleteJson("/api/v1/messages/{$message['id']}")->assertForbidden()->assertJsonPath('code', 'message_not_deletable');

    Sanctum::actingAs($this->layla);
    $this->travel(16)->minutes();
    $this->patchJson("/api/v1/messages/{$message['id']}", ['body' => 'Too late'])->assertForbidden();

    Sanctum::actingAs($this->mona);
    $this->deleteJson("/api/v1/messages/{$message['id']}")->assertOk()->assertJsonPath('data.deleted', true)->assertJsonPath('data.body', null);
    $this->getJson("/api/v1/messages/conversations/{$general['id']}/messages")->assertJsonPath('data.0.deleted', true);

    $audit = AuditLog::query()->withoutGlobalScopes()->where('action', 'message.removed')->sole();
    expect($audit->before)->toBe(['body' => 'Hello everyone']);
});

it('keeps #general for everyone and hides archived channels', function () {
    $general = conversationNamed('general');
    $this->patchJson("/api/v1/messages/channels/{$general['id']}", ['audience' => 'mentors'])->assertConflict()->assertJsonPath('code', 'default_channel_locked');
    $this->deleteJson("/api/v1/messages/channels/{$general['id']}")->assertConflict();

    $channel = $this->postJson('/api/v1/messages/channels', ['name' => 'Random', 'audience' => 'everyone'])->json('data');
    $this->patchJson("/api/v1/messages/channels/{$channel['id']}", ['name' => 'Off topic', 'description' => 'Anything goes'])
        ->assertOk()->assertJsonPath('data.name', 'Off topic')->assertJsonPath('data.slug', 'random');
    $this->deleteJson("/api/v1/messages/channels/{$channel['id']}")->assertOk();

    expect(channelNames())->toBe(['general'])
        ->and(AuditLog::query()->withoutGlobalScopes()->whereIn('action', ['channel.created', 'channel.updated', 'channel.archived'])->count())->toBe(3);
    $this->getJson("/api/v1/messages/conversations/{$channel['id']}/messages")->assertNotFound();
    // A new channel may reuse an archived channel's name.
    $this->postJson('/api/v1/messages/channels', ['name' => 'Off topic', 'audience' => 'everyone'])->assertCreated();
});

it('authorizes realtime channels for readers of the conversation only, inside the organization', function () {
    $general = conversationNamed('general');
    $mentors = $this->postJson('/api/v1/messages/channels', ['name' => 'Mentors', 'audience' => 'mentors'])->json('data');
    [$other, $stranger] = ownedOrganization(['name' => 'Other']);
    $channel = app(ConversationChannel::class);
    $tenant = app(TenantContext::class);

    expect($tenant->runAs($this->organization->id, fn () => $channel->join($this->layla, $general['id'])))->toBeTrue()
        ->and($tenant->runAs($this->organization->id, fn () => $channel->join($this->layla, $mentors['id'])))->toBeFalse()
        ->and($tenant->runAs($this->organization->id, fn () => $channel->join($this->omar, $mentors['id'])))->toBeTrue()
        ->and($tenant->runAs($this->organization->id, fn () => $channel->join($stranger, $general['id'])))->toBeFalse()
        ->and($tenant->runAs($other->id, fn () => $channel->join($stranger, $general['id'])))->toBeFalse();

    // Another organization's conversation is not found over the API either.
    Sanctum::actingAs($stranger);
    $this->getJson("/api/v1/messages/conversations/{$general['id']}/messages")->assertNotFound();
    expect(Message::query()->withoutGlobalScopes()->count())->toBe(0);
});
