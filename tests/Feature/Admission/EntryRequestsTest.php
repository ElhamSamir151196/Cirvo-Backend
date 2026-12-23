<?php

use App\Modules\Admission\Models\RoomEntryRequest;
use App\Modules\Audit\Models\AuditLog;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;

const SECRET_ROOM = '/api/v1/workspaces/masar-hq/rooms/secret';

beforeEach(function (): void {
    Queue::fake();
    config(['services.world.service_key' => 'service-key']);
    [$this->organization, $this->admin] = ownedOrganization(['name' => 'Masar HQ']);
    $this->student = memberOf($this->organization, attributes: ['name' => 'Nour Khalil']);
    $this->withHeader('X-Organization', $this->organization->slug);

    Sanctum::actingAs($this->admin);
    $this->workspace = $this->getJson('/api/v1/workspaces')->json('data.0');
    $this->room = $this->postJson('/api/v1/workspaces/masar-hq/rooms', ['name' => 'Secret', 'is_private' => true, 'type' => 'meeting'])->json('data');
    Sanctum::actingAs($this->student);
});

function ask(): string
{
    return test()->postJson(SECRET_ROOM.'/entry-requests')->assertCreated()->assertJsonPath('data.status', 'pending')->json('data.id');
}

function canEnterSecret(): bool
{
    Sanctum::actingAs(test()->student);

    return test()->getJson(SECRET_ROOM)->assertOk()->json('data.can_enter');
}

it('lets a member in for this visit once an admin agrees', function (): void {
    $id = ask();
    expect(ask())->toBe($id)->and(canEnterSecret())->toBeFalse();

    Sanctum::actingAs($this->admin);
    $this->getJson('/api/v1/entry-requests')->assertOk()->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.name', 'Nour Khalil')->assertJsonPath('data.0.room', 'Secret')->assertJsonPath('data.0.kind', 'member');
    $this->postJson("/api/v1/entry-requests/{$id}/approve")->assertOk();
    $this->postJson("/api/v1/entry-requests/{$id}/deny")->assertStatus(409)->assertJsonPath('code', 'entry_already_decided');
    $this->getJson('/api/v1/entry-requests')->assertJsonCount(0, 'data');

    expect(canEnterSecret())->toBeTrue()
        ->and(AuditLog::query()->withoutGlobalScopes()->where('action', 'entry.approved')->count())->toBe(1);
    $this->getJson("/api/v1/entry-requests/{$id}")->assertJsonPath('data.status', 'approved');
    $this->postJson(SECRET_ROOM.'/entry-requests')->assertStatus(409)->assertJsonPath('code', 'entry_not_needed');

    // Staying in the office keeps the entry; it runs out after they left.
    $this->travel(10)->minutes();
    $this->postJson('/api/v1/internal/world/presence', ['events' => [[
        'event_id' => (string) Str::uuid(), 'user_id' => $this->student->id, 'organization_id' => $this->organization->id, 'connection_id' => 'world-1', 'type' => 'heartbeat',
    ]]], ['Authorization' => 'Bearer service-key'])->assertOk();
    $this->travel(10)->minutes();
    expect(canEnterSecret())->toBeTrue();
    $this->travel(6)->minutes();
    expect(canEnterSecret())->toBeFalse();
});

it('puts the member on the list when they are always let in, and forgets them when taken off it', function (): void {
    $id = ask();
    Sanctum::actingAs($this->admin);
    $this->postJson("/api/v1/entry-requests/{$id}/approve", ['always' => true])->assertOk();
    $this->travel(1)->days();
    expect(canEnterSecret())->toBeTrue();

    RoomEntryRequest::query()->withoutGlobalScopes()->update(['granted_until' => now()->addMinutes(5)]);
    Sanctum::actingAs($this->admin);
    $this->putJson(SECRET_ROOM.'/members', ['user_ids' => []])->assertOk();
    expect(canEnterSecret())->toBeFalse();
});

it('turns a member away, who may ask again', function (): void {
    $id = ask();
    Sanctum::actingAs($this->admin);
    $this->postJson("/api/v1/entry-requests/{$id}/deny")->assertOk();

    expect(canEnterSecret())->toBeFalse();
    $this->getJson("/api/v1/entry-requests/{$id}")->assertJsonPath('data.status', 'denied');
    expect(ask())->not->toBe($id);
});

it('forgets people who stopped waiting', function (): void {
    $id = ask();
    $this->travel(90)->seconds();
    $this->getJson("/api/v1/entry-requests/{$id}")->assertOk();
    $this->travel(90)->seconds();
    Sanctum::actingAs($this->admin);
    $this->getJson('/api/v1/entry-requests')->assertJsonCount(1, 'data');
    $this->travel(60)->seconds();
    $this->getJson('/api/v1/entry-requests')->assertJsonCount(0, 'data');

    Sanctum::actingAs($this->student);
    $this->deleteJson("/api/v1/entry-requests/{$id}")->assertOk();
    $this->getJson("/api/v1/entry-requests/{$id}")->assertNotFound();
});

it('lets only admins of the same company answer, and only the asker follow a request', function (): void {
    $id = ask();
    $this->getJson('/api/v1/entry-requests')->assertForbidden();
    $this->postJson("/api/v1/entry-requests/{$id}/approve")->assertForbidden();

    Sanctum::actingAs(memberOf($this->organization));
    $this->getJson("/api/v1/entry-requests/{$id}")->assertNotFound();

    [$other, $stranger] = ownedOrganization();
    Sanctum::actingAs($stranger);
    $this->withHeader('X-Organization', $other->slug)->postJson("/api/v1/entry-requests/{$id}/approve")->assertNotFound();
});

it('shows waiting guests to the admin too', function (): void {
    Sanctum::actingAs($this->admin);
    $booth = $this->postJson('/api/v1/workspaces/masar-hq/rooms', ['name' => 'Booth', 'allow_guests' => true])->json('data');
    $link = $this->postJson('/api/v1/access-links', [
        'type' => 'guest', 'workspace_id' => $this->workspace['id'], 'room_id' => $booth['id'],
        'expires_at' => now()->addDay()->toIso8601String(), 'max_uses' => 5, 'requires_approval' => true,
    ])->assertCreated()->json('data');
    $guest = $this->postJson('/api/v1/guest-links/'.substr($link['url'], strrpos($link['url'], '/') + 1).'/join', ['display_name' => 'Nadia'])->assertCreated()->json('data');

    $this->getJson('/api/v1/entry-requests')->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.kind', 'guest')->assertJsonPath('data.0.room', 'Booth')->assertJsonPath('data.0.link_id', $link['link']['id']);

    $this->travel(3)->minutes();
    $this->getJson('/api/v1/entry-requests')->assertJsonCount(0, 'data');
    $this->getJson('/api/v1/guest-session', ['X-Guest-Token' => $guest['token']])->assertOk();
    $this->getJson('/api/v1/entry-requests')->assertJsonCount(1, 'data');
});
