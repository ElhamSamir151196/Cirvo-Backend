<?php

use App\Modules\Attendance\Models\AttendanceEvent;
use App\Modules\Organization\Enums\MemberStatus;
use App\Modules\Organization\Enums\OrganizationRole;
use App\Modules\Organization\Models\OrganizationMember;
use App\Modules\Workspace\Models\Workspace;
use App\Modules\World\Services\WorldTickets;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    config(['services.world' => ['url' => 'ws://world.test', 'ticket_secret' => str_repeat('s', 64), 'service_key' => 'service-key']]);

    [$this->organization, $this->owner] = ownedOrganization(['name' => 'Acme']);
    Sanctum::actingAs($this->owner);
    $this->getJson('/api/v1/workspaces')->assertOk();
    $this->postJson('/api/v1/workspaces/acme/rooms', ['name' => 'Studio A', 'type' => 'open'])->assertCreated();
    $this->postJson('/api/v1/workspaces/acme/rooms', ['name' => 'Board room', 'type' => 'meeting', 'is_private' => true])->assertCreated();
    $this->workspace = Workspace::query()->withoutGlobalScopes()->where('slug', 'acme')->sole();

    $this->student = memberOf($this->organization);
});

it('serves the generated office with room access for the viewer', function () {
    $admin = $this->getJson('/api/v1/workspaces/acme/world')
        ->assertOk()
        ->assertJsonPath('data.workspace.slug', 'acme')
        ->assertJsonPath('data.source', 'generated')
        ->assertJsonPath('data.tile_size', 32)
        ->assertJsonCount(3, 'data.rooms');
    // Rooms keep the display order of the Rooms page; admins may enter every room.
    $listed = collect($this->getJson('/api/v1/workspaces/acme/rooms')->json('data'))->pluck('name')->all();
    expect(collect($admin->json('data.rooms'))->pluck('name')->all())->toBe($listed)
        ->and(collect($admin->json('data.rooms'))->every(fn ($room) => $room['can_enter']))->toBeTrue();

    Sanctum::actingAs($this->student);
    $response = $this->getJson('/api/v1/workspaces/acme/world', ['X-Organization' => 'acme'])->assertOk();
    $rooms = collect($response->json('data.rooms'))->keyBy('name');
    expect($rooms['Studio A']['can_enter'])->toBeTrue()
        ->and($rooms['Board room']['can_enter'])->toBeFalse()
        ->and($rooms['Board room']['is_private'])->toBeTrue()
        ->and($response->json('data.collision'))->toHaveCount($response->json('data.height'));

    // Another company's workspace is not found.
    [, $stranger] = ownedOrganization(['name' => 'Other']);
    Sanctum::actingAs($stranger);
    $this->getJson('/api/v1/workspaces/acme/world')->assertNotFound();
});

it('uses the uploaded Tiled map and the rooms drawn on it', function () {
    $map = ['orientation' => 'orthogonal', 'width' => 12, 'height' => 10, 'tilewidth' => 32, 'tileheight' => 32, 'layers' => [
        ['name' => 'collision', 'type' => 'tilelayer', 'data' => array_merge(array_fill(0, 12, 1), array_fill(0, 108, 0))],
    ]];
    $this->putJson('/api/v1/workspaces/acme/map', ['map' => $map])->assertOk();
    $this->patchJson('/api/v1/workspaces/acme/rooms/studio-a', ['area' => ['x' => 1, 'y' => 2, 'width' => 4, 'height' => 3]])->assertOk();

    $this->getJson('/api/v1/workspaces/acme/world')
        ->assertOk()
        ->assertJsonPath('data.source', 'uploaded')
        ->assertJsonPath('data.collision.0', str_repeat('#', 12))
        ->assertJsonCount(1, 'data.rooms')
        ->assertJsonPath('data.rooms.0.area', ['x' => 1, 'y' => 2, 'width' => 4, 'height' => 3]);

    // Encoded (base64) tile data can't be read for collision.
    $map['layers'][0]['data'] = 'eJzt0DENAAAA';
    $this->putJson('/api/v1/workspaces/acme/map', ['map' => $map])->assertUnprocessable()->assertJsonValidationErrors('map.layers.0.data');
});

it('issues one-minute tickets signed for the world server', function () {
    Sanctum::actingAs($this->student);
    $this->travelTo('2026-12-01 08:00:00');

    $data = $this->postJson('/api/v1/workspaces/acme/world/ticket', [], ['X-Organization' => 'acme'])->assertOk()->json('data');

    expect($data['url'])->toBe('ws://world.test')
        ->and($data['expires_at'])->toBe('2026-12-01T08:01:00Z');

    // The decoder checks expiry against the test clock.
    JWT::$timestamp = now()->getTimestamp();
    $claims = (array) JWT::decode($data['ticket'], new Key(str_repeat('s', 64), 'HS256'));
    $publicRooms = collect($this->getJson('/api/v1/workspaces/acme/world', ['X-Organization' => 'acme'])->json('data.rooms'))->where('can_enter', true)->pluck('id')->all();

    expect($claims['iss'])->toBe(WorldTickets::ISSUER)
        ->and($claims['aud'])->toBe(WorldTickets::AUDIENCE)
        ->and($claims['sub'])->toBe($this->student->id)
        ->and($claims['name'])->toBe($this->student->name)
        ->and($claims['role'])->toBe('student')
        ->and($claims['org'])->toBe($this->organization->id)
        ->and($claims['ws'])->toBe($this->workspace->id)
        ->and($claims['exp'] - $claims['iat'])->toBe(60)
        ->and(Str::isUuid($claims['jti']))->toBeTrue()
        ->and($claims['rooms'])->toEqualCanonicalizing($publicRooms)
        ->and($claims['rooms'])->toHaveCount(2);

    JWT::$timestamp = null;

    // Without a configured secret the office is unavailable, not broken.
    config(['services.world.ticket_secret' => null]);
    $this->postJson('/api/v1/workspaces/acme/world/ticket', [], ['X-Organization' => 'acme'])->assertStatus(503)->assertJsonPath('code', 'world_unavailable');
});

it('gives the world server the workspace only with the service key', function () {
    $this->app['auth']->forgetGuards();
    $url = "/api/v1/internal/world/workspaces/{$this->workspace->id}";

    $this->getJson($url)->assertUnauthorized();
    $this->getJson($url, ['Authorization' => 'Bearer wrong'])->assertUnauthorized();

    $this->getJson($url, ['Authorization' => 'Bearer service-key'])
        ->assertOk()
        ->assertJsonPath('data.workspace.organization_id', $this->organization->id)
        ->assertJsonPath('data.heartbeat_interval_seconds', 30)
        ->assertJsonCount(3, 'data.rooms')
        ->assertJsonMissingPath('data.rooms.0.can_enter');

    $this->getJson('/api/v1/internal/world/workspaces/'.Str::uuid(), ['Authorization' => 'Bearer service-key'])->assertNotFound();

    config(['services.world.service_key' => '']);
    $this->getJson($url, ['Authorization' => 'Bearer '])->assertStatus(503);
});

it('stores presence reported by the world server once, for active members only', function () {
    $this->app['auth']->forgetGuards();
    $this->travelTo('2026-12-01 08:00:00');
    $suspended = memberOf($this->organization);
    OrganizationMember::query()->withoutGlobalScopes()->where('user_id', $suspended->id)->update(['status' => MemberStatus::Suspended]);
    $outsider = memberOf(ownedOrganization()[0], OrganizationRole::Mentor);

    $event = fn (string $type, $user, ?string $id = null, ?string $org = null) => [
        'event_id' => $id ?? (string) Str::uuid(),
        'user_id' => $user->id,
        'organization_id' => $org ?? $this->organization->id,
        'connection_id' => 'world-conn-1',
        'type' => $type,
    ];
    $joined = $event('joined', $this->student);

    $this->postJson('/api/v1/internal/world/presence', ['events' => [$joined]])->assertUnauthorized();

    $this->postJson('/api/v1/internal/world/presence', ['events' => [
        $joined,
        $event('heartbeat', $this->student),
        $event('joined', $suspended),
        // Someone of another company reported against this one: ignored.
        $event('joined', $outsider),
    ]], ['Authorization' => 'Bearer service-key'])
        ->assertOk()
        ->assertJsonPath('data.stored', 2)
        ->assertJsonPath('data.ignored', 2);

    // A retried batch is stored once.
    $this->postJson('/api/v1/internal/world/presence', ['events' => [$joined]], ['Authorization' => 'Bearer service-key'])->assertOk();

    $events = AttendanceEvent::query()->withoutGlobalScopes()->orderBy('occurred_at')->get();
    expect($events)->toHaveCount(2)
        ->and($events->pluck('type.value')->all())->toBe(['joined', 'heartbeat'])
        ->and($events->pluck('source.value')->unique()->all())->toBe(['world'])
        ->and($events->pluck('organization_id')->unique()->all())->toBe([$this->organization->id])
        ->and($events->first()->connection_id)->toBe('world-conn-1');

    $this->postJson('/api/v1/internal/world/presence', ['events' => [[...$joined, 'type' => 'break_started']]], ['Authorization' => 'Bearer service-key'])
        ->assertUnprocessable();
});
