<?php

use App\Modules\Media\Jobs\RemoveMediaParticipant;
use App\Modules\Workspace\Models\Room;
use App\Modules\Workspace\Models\Workspace;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;

const TICKET_SECRET = 'ssssssssssssssssssssssssssssssssssssssssssssssssssssssssssssssss';
const LIVEKIT_SECRET = 'livekit-secret-livekit-secret-livekit-secret';

beforeEach(function () {
    config([
        'services.world' => ['url' => 'ws://world.test', 'ticket_secret' => TICKET_SECRET, 'service_key' => 'service-key'],
        'media.drivers.livekit' => ['url' => 'wss://media.test', 'api_key' => 'APIkey', 'api_secret' => LIVEKIT_SECRET, 'timeout' => 5],
    ]);

    [$this->organization, $this->owner] = ownedOrganization(['name' => 'Acme']);
    Sanctum::actingAs($this->owner);
    $this->getJson('/api/v1/workspaces')->assertOk();
    $this->postJson('/api/v1/workspaces/acme/rooms', ['name' => 'Studio A', 'type' => 'open'])->assertCreated();
    $this->postJson('/api/v1/workspaces/acme/rooms', ['name' => 'Board room', 'type' => 'meeting', 'is_private' => true])->assertCreated();
    $this->postJson('/api/v1/workspaces/acme/rooms', ['name' => 'Huddle', 'type' => 'meeting'])->assertCreated();
    $this->postJson('/api/v1/workspaces/acme/rooms', ['name' => 'Focus pod', 'type' => 'focus'])->assertCreated();
    $this->putJson('/api/v1/workspaces/acme/rooms/huddle/rules', ['features' => ['screen_share' => true, 'camera' => false]])->assertOk();

    $this->workspace = Workspace::query()->withoutGlobalScopes()->where('slug', 'acme')->sole();
    $this->rooms = Room::query()->withoutGlobalScopes()->get()->keyBy('slug');
    $this->student = memberOf($this->organization, attributes: ['name' => 'Nour Khalil']);
});

/** A pass as the world server signs it. */
function mediaPass(array $claims = [], string $secret = TICKET_SECRET): string
{
    return JWT::encode([
        'iss' => 'cirvo-world',
        'aud' => 'cirvo-api',
        'iat' => time(),
        'exp' => time() + 60,
        'kind' => 'nearby',
        'space' => 'near-'.Str::uuid(),
        'room' => null,
        ...$claims,
    ], $secret, 'HS256');
}

function decodeMediaToken(string $token): array
{
    return json_decode(json_encode(JWT::decode($token, new Key(LIVEKIT_SECRET, 'HS256'))), true);
}

it('gives a join token for a nearby conversation in the hallway: talk and camera, no screen', function () {
    Sanctum::actingAs($this->student);
    $space = 'near-'.Str::uuid();

    $response = $this->postJson('/api/v1/media/token', ['pass' => mediaPass(['sub' => $this->student->id, 'org' => $this->organization->id, 'ws' => $this->workspace->id, 'space' => $space])], ['X-Organization' => 'acme'])
        ->assertOk()
        ->assertJsonPath('data.url', 'wss://media.test')
        ->assertJsonPath('data.kind', 'nearby')
        ->assertJsonPath('data.space', $space)
        ->assertJsonPath('data.identity', $this->student->id)
        ->assertJsonPath('data.allowed', ['microphone' => true, 'camera' => true, 'screen_share' => false]);

    $room = "cirvo.{$this->organization->id}.{$this->workspace->id}.{$space}";
    expect($response->json('data.room'))->toBe($room);

    $claims = decodeMediaToken($response->json('data.token'));
    expect($claims['iss'])->toBe('APIkey')
        ->and($claims['sub'])->toBe($this->student->id)
        ->and($claims['name'])->toBe('Nour Khalil')
        ->and(json_decode($claims['metadata'], true))->toBe(['role' => 'student'])
        ->and($claims['exp'] - $claims['nbf'])->toBe(900)
        ->and($claims['video'])->toBe([
            'room' => $room, 'roomJoin' => true, 'canSubscribe' => true, 'canPublishData' => true, 'canPublish' => true,
            'canPublishSources' => ['microphone', 'camera'],
        ]);
});

it('uses the meeting room media settings', function () {
    $huddle = $this->rooms['huddle'];
    Sanctum::actingAs($this->student);

    $response = $this->postJson('/api/v1/media/token', ['pass' => mediaPass([
        'sub' => $this->student->id, 'org' => $this->organization->id, 'ws' => $this->workspace->id, 'kind' => 'room', 'space' => "room-{$huddle->id}", 'room' => $huddle->id,
    ])], ['X-Organization' => 'acme'])->assertOk()
        ->assertJsonPath('data.kind', 'room')
        ->assertJsonPath('data.allowed', ['microphone' => true, 'camera' => false, 'screen_share' => true]);

    expect(decodeMediaToken($response->json('data.token'))['video']['canPublishSources'])->toBe(['microphone', 'screen_share', 'screen_share_audio']);
});

it('refuses passes that are forged, expired, someone else\'s or for a place the member may not be', function () {
    $board = $this->rooms['board-room'];
    $focus = $this->rooms['focus-pod'];
    $mine = ['sub' => $this->student->id, 'org' => $this->organization->id, 'ws' => $this->workspace->id];
    Sanctum::actingAs($this->student);

    $refused = fn (string $pass) => $this->postJson('/api/v1/media/token', ['pass' => $pass], ['X-Organization' => 'acme'])
        ->assertForbidden()->assertJsonPath('code', 'media_pass_invalid');

    $refused(mediaPass($mine, str_repeat('x', 64)));                                            // wrong secret
    $refused(mediaPass([...$mine, 'exp' => time() - 10]));                                       // expired
    $refused(mediaPass([...$mine, 'iss' => 'cirvo-api']));                                       // not from the world server
    $refused(mediaPass([...$mine, 'sub' => $this->owner->id]));                                   // someone else's
    $refused(mediaPass([...$mine, 'kind' => 'room', 'space' => "room-{$board->id}", 'room' => $board->id])); // private room
    $refused(mediaPass([...$mine, 'kind' => 'nearby', 'room' => $focus->id]));                    // quiet room
    $refused(mediaPass([...$mine, 'kind' => 'room', 'space' => 'room-'.Str::uuid(), 'room' => $focus->id])); // space isn't the room

    // Another organization's member with a pass for this workspace.
    [$other, $stranger] = ownedOrganization(['name' => 'Other']);
    Sanctum::actingAs($stranger);
    $this->postJson('/api/v1/media/token', ['pass' => mediaPass(['sub' => $stranger->id, 'org' => $this->organization->id, 'ws' => $this->workspace->id])], ['X-Organization' => 'other'])
        ->assertForbidden();
    $this->postJson('/api/v1/media/token', ['pass' => mediaPass(['sub' => $stranger->id, 'org' => $other->id, 'ws' => $this->workspace->id])], ['X-Organization' => 'other'])
        ->assertForbidden()->assertJsonPath('code', 'media_pass_invalid');
});

it('says when audio and video are not configured', function () {
    config(['media.drivers.livekit.api_secret' => null]);
    Sanctum::actingAs($this->student);

    $this->postJson('/api/v1/media/token', ['pass' => mediaPass(['sub' => $this->student->id, 'org' => $this->organization->id, 'ws' => $this->workspace->id])], ['X-Organization' => 'acme'])
        ->assertStatus(503)
        ->assertJsonPath('code', 'media_unavailable');
});

it('removes members who left a conversation from its media room', function () {
    $space = 'near-'.Str::uuid();
    $event = ['user_id' => $this->student->id, 'organization_id' => $this->organization->id, 'workspace_id' => $this->workspace->id, 'space' => $space];

    $this->postJson('/api/v1/internal/world/media/left', ['events' => [$event]])->assertUnauthorized();

    Queue::fake();
    $this->postJson('/api/v1/internal/world/media/left', ['events' => [$event]], ['Authorization' => 'Bearer service-key'])
        ->assertOk()
        ->assertJsonPath('data.queued', 1);
    $this->postJson('/api/v1/internal/world/media/left', ['events' => [[...$event, 'space' => 'lobby']]], ['Authorization' => 'Bearer service-key'])
        ->assertUnprocessable();

    $room = "cirvo.{$this->organization->id}.{$this->workspace->id}.{$space}";
    Queue::assertPushed(RemoveMediaParticipant::class, fn ($job) => $job->room === $room && $job->identity === $this->student->id);

    // The job calls LiveKit's server API with an admin token for that room only; "not found" is fine.
    Http::fake(['media.test/*' => Http::sequence()->push([], 200)->push(['code' => 'not_found'], 404)]);
    $job = new RemoveMediaParticipant($room, $this->student->id);
    app()->call([$job, 'handle']);
    app()->call([$job, 'handle']);

    Http::assertSent(function ($request) use ($room) {
        $admin = decodeMediaToken(Str::after($request->header('Authorization')[0], 'Bearer '));

        return $request->url() === 'https://media.test/twirp/livekit.RoomService/RemoveParticipant'
            && $request['room'] === $room
            && $request['identity'] === $this->student->id
            && $admin['video'] === ['room' => $room, 'roomAdmin' => true];
    });
});
