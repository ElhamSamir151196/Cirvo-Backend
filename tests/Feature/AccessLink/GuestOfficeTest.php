<?php

use App\Modules\Workspace\Models\Workspace;
use App\Modules\World\Services\WorldTickets;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    $this->secret = str_repeat('s', 64);
    config([
        'services.world' => ['url' => 'ws://world.test', 'ticket_secret' => $this->secret, 'service_key' => 'service-key'],
        'media.drivers.livekit' => ['url' => 'wss://media.test', 'api_key' => 'APIkey', 'api_secret' => str_repeat('k', 40), 'timeout' => 5],
    ]);

    [$this->organization, $this->owner] = ownedOrganization(['name' => 'Acme']);
    Sanctum::actingAs($this->owner);
    $this->getJson('/api/v1/workspaces')->assertOk();
    $this->booth = $this->postJson('/api/v1/workspaces/acme/rooms', ['name' => 'Guest booth', 'type' => 'meeting', 'allow_guests' => true])->assertCreated()->json('data');
    $this->postJson('/api/v1/workspaces/acme/rooms', ['name' => 'Secret lab', 'type' => 'meeting', 'is_private' => true])->assertCreated();
    $this->putJson('/api/v1/workspaces/acme/rooms/guest-booth/rules', ['features' => ['camera' => false]])->assertOk();
    $this->workspace = Workspace::query()->withoutGlobalScopes()->where('slug', 'acme')->sole();

    /** Joins through a new guest link; returns the link, the guest and the request header. */
    $this->visit = function (array $link = []): array {
        $created = $this->postJson('/api/v1/access-links', [
            'type' => 'guest', 'workspace_id' => $this->workspace->id, 'room_id' => $this->booth['id'],
            'expires_at' => now()->addDays(2)->toIso8601String(), 'max_uses' => 5, 'permissions' => ['screen_share' => false], ...$link,
        ])->assertCreated()->json('data');
        $joined = $this->postJson('/api/v1/guest-links/'.basename($created['url']).'/join', ['display_name' => 'Nadia Visitor'])->assertCreated()->json('data');

        return [$created['link'], $joined, ['X-Guest-Token' => $joined['token']]];
    };
    $this->pass = fn (array $claims) => JWT::encode([
        'iss' => 'cirvo-world', 'aud' => 'cirvo-api', 'iat' => time(), 'exp' => time() + 60, 'org' => $this->organization->id, 'ws' => $this->workspace->id,
        'kind' => 'room', 'space' => 'room-'.$this->booth['id'], 'room' => $this->booth['id'], ...$claims,
    ], $this->secret, 'HS256');
    $this->guestsInside = fn () => $this->getJson("/api/v1/internal/world/workspaces/{$this->workspace->id}", ['Authorization' => 'Bearer service-key'])->assertOk()->json('data.guests');
});

it('shows an approved guest only their room', function () {
    [, , $header] = ($this->visit)();

    $map = $this->getJson('/api/v1/guest-session/world', $header)->assertOk()
        ->assertJsonCount(1, 'data.rooms')
        ->assertJsonPath('data.rooms.0.name', 'Guest booth')
        ->assertJsonPath('data.rooms.0.can_enter', true)
        ->json('data');
    expect(json_encode($map))->not->toContain('Secret lab');

    $area = $map['rooms'][0]['area'];
    foreach ($map['collision'] as $y => $row) {
        expect(strlen($row))->toBe($map['width']);
        foreach (str_split($row) as $x => $tile) {
            if ($x < $area['x'] || $x >= $area['x'] + $area['width'] || $y < $area['y'] || $y >= $area['y'] + $area['height']) {
                expect($tile)->toBe('#');
            }
        }
    }
    expect(implode('', $map['collision']))->toContain('.');
});

it('gives the guest a world ticket for that room until the visit ends', function () {
    [, $joined, $header] = ($this->visit)();

    $ticket = $this->postJson('/api/v1/guest-session/world/ticket', [], $header)->assertOk()->assertJsonPath('data.url', 'ws://world.test')->json('data.ticket');
    $claims = (array) JWT::decode($ticket, new Key($this->secret, 'HS256'));

    expect($claims)->toMatchArray([
        'aud' => WorldTickets::AUDIENCE, 'sub' => $joined['guest']['id'], 'name' => 'Nadia Visitor', 'role' => 'guest',
        'ws' => $this->workspace->id, 'rooms' => [$this->booth['id']], 'guest' => true, 'until' => strtotime($joined['guest']['expires_at']), 'chat' => true,
    ])->and(($this->guestsInside)())->toBe([$joined['guest']['id']]);
});

it('puts the chat permission of the link in the ticket', function () {
    [, $joined, $header] = ($this->visit)(['permissions' => ['chat' => false]]);

    $ticket = $this->postJson('/api/v1/guest-session/world/ticket', [], $header)->assertOk()->json('data.ticket');
    expect($joined['permissions']['chat'])->toBeFalse()
        ->and(JWT::decode($ticket, new Key($this->secret, 'HS256'))->chat)->toBeFalse();
});

it('allows only what both the link and the room allow', function () {
    // The room forbids the camera, the link forbids screen sharing.
    [, $joined, $header] = ($this->visit)();
    expect($joined['permissions'])->toEqual(['microphone' => true, 'camera' => false, 'screen_share' => false, 'chat' => true]);

    $response = $this->postJson('/api/v1/guest-session/media/token', ['pass' => ($this->pass)(['sub' => $joined['guest']['id']])], $header)->assertOk()
        ->assertJsonPath('data.identity', $joined['guest']['id'])
        ->assertJsonPath('data.allowed', ['microphone' => true, 'camera' => false, 'screen_share' => false]);
    $claims = json_decode(json_encode(JWT::decode($response->json('data.token'), new Key(str_repeat('k', 40), 'HS256'))), true);
    expect($claims['video']['canPublishSources'])->toBe(['microphone'])
        ->and(json_decode($claims['metadata'], true))->toBe(['role' => 'guest']);

    // Someone else's pass, or one for the hallway.
    $this->postJson('/api/v1/guest-session/media/token', ['pass' => ($this->pass)(['sub' => $this->owner->id])], $header)->assertForbidden()->assertJsonPath('code', 'media_pass_invalid');
    $this->postJson('/api/v1/guest-session/media/token', ['pass' => ($this->pass)(['sub' => $joined['guest']['id'], 'kind' => 'nearby', 'space' => 'near-'.fake()->uuid(), 'room' => null])], $header)->assertForbidden();
});

it('keeps guests out until a host lets them in', function () {
    [$link, $joined, $header] = ($this->visit)(['requires_approval' => true]);

    $this->getJson('/api/v1/guest-session/world', $header)->assertForbidden()->assertJsonPath('code', 'guest_not_admitted');
    $this->postJson('/api/v1/guest-session/world/ticket', [], $header)->assertForbidden();
    $this->postJson('/api/v1/guest-session/media/token', ['pass' => ($this->pass)(['sub' => $joined['guest']['id']])], $header)->assertForbidden();
    expect(($this->guestsInside)())->toBe([]);

    $this->postJson("/api/v1/access-links/{$link['id']}/guests/{$joined['guest']['id']}/approve")->assertOk();
    $this->getJson('/api/v1/guest-session/world', $header)->assertOk();
});

it('ends the visit when the link is revoked, the room stops allowing guests, or without a token', function () {
    [$link, , $header] = ($this->visit)();
    [, , $other] = ($this->visit)();

    $this->deleteJson("/api/v1/access-links/{$link['id']}")->assertOk();
    $this->postJson('/api/v1/guest-session/world/ticket', [], $header)->assertStatus(410);
    expect(($this->guestsInside)())->toHaveCount(1);

    $this->putJson('/api/v1/workspaces/acme/rooms/guest-booth/rules', ['allow_guests' => false])->assertOk();
    $this->postJson('/api/v1/guest-session/world/ticket', [], $other)->assertStatus(410)->assertJsonPath('code', 'link_unavailable');
    expect(($this->guestsInside)())->toBe([]);

    $this->getJson('/api/v1/guest-session/world')->assertStatus(410);
});

it('knows which guests are really in the room, not only who was let in', function () {
    [$link, $joined] = ($this->visit)();
    $inside = fn () => $this->getJson("/api/v1/access-links/{$link['id']}/guests")->assertOk()->json('data.0.is_inside');
    $signal = fn (string $type) => $this->postJson('/api/v1/internal/world/presence', ['events' => [[
        'event_id' => fake()->uuid(), 'user_id' => $joined['guest']['id'], 'organization_id' => $this->organization->id, 'connection_id' => 'c1', 'type' => $type,
    ]]], ['Authorization' => 'Bearer service-key'])->assertOk()->assertJsonPath('data.stored', 1);

    expect($inside())->toBeFalse();
    $signal('joined');
    expect($inside())->toBeTrue();
    $signal('left');
    expect($inside())->toBeFalse();

    // The world server went away without a word.
    $signal('heartbeat');
    $this->travel(5)->minutes();
    expect($inside())->toBeFalse();
});
