<?php

use App\Modules\Organization\Enums\OrganizationRole;
use App\Modules\Recording\Models\DriveConnection;
use App\Modules\Recording\Models\Recording;
use App\Shared\Tenancy\TenantContext;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;

const UPLOAD_URL = 'https://www.googleapis.com/upload/drive/v3/files?uploadType=resumable&upload_id=u-1';

beforeEach(function (): void {
    config(['drive.drivers.google.client_id' => 'client', 'drive.drivers.google.client_secret' => 'secret']);
    [$this->organization, $this->admin] = ownedOrganization(['slug' => 'acme', 'name' => 'Masar Bootcamp', 'timezone' => 'Africa/Cairo']);
    $this->mentor = memberOf($this->organization, OrganizationRole::Mentor);
    $this->student = memberOf($this->organization);
    $this->withHeader('X-Organization', 'acme');

    Sanctum::actingAs($this->admin);
    $this->postJson('/api/v1/workspaces', ['name' => 'HQ'])->assertCreated();
    $this->room = $this->postJson('/api/v1/workspaces/hq/rooms', ['name' => 'Studio: A/B', 'type' => 'meeting'])->assertCreated()->json('data');
    $this->postJson('/api/v1/workspaces/hq/rooms', ['name' => 'Desks', 'type' => 'open'])->assertCreated();
    $this->putJson("/api/v1/workspaces/hq/rooms/{$this->room['slug']}/rules", ['features' => ['recording' => true]])->assertOk();
});

function startRecording(): string
{
    return test()->postJson('/api/v1/recordings', ['room_id' => test()->room['id'], 'mime_type' => 'video/webm;codecs=vp9,opus'])->assertCreated()->json('data.id');
}

function connectDrive(array $attributes = []): DriveConnection
{
    return app(TenantContext::class)->runAs(test()->organization->id, fn () => DriveConnection::query()->create([
        'email' => 'ops@masar.test', 'refresh_token' => 'rt', 'access_token' => 'at', 'access_token_expires_at' => now()->addHour(),
        'folder_name' => 'Cirvo Recordings', 'status' => 'connected', ...$attributes,
    ]));
}

/** A stand-in for Drive: `$state` answers the "how far is it" request. */
function fakeDrive(Closure $state): void
{
    $folders = 0;
    Http::fake(function ($request) use ($state, &$folders) {
        $url = $request->url();

        return match (true) {
            $request->method() === 'PUT' => $state(),
            str_contains($url, '/upload/drive/v3/files') => Http::response(['id' => 'f'], 200, ['Location' => UPLOAD_URL]),
            str_contains($url, '/drive/v3/files/file-1') => Http::response(['id' => 'file-1', 'webViewLink' => 'https://drive.google.com/file/d/file-1/view', 'size' => '3000']),
            $request->method() === 'POST' => Http::response(['id' => 'folder-'.(++$folders)]),
            default => Http::response(['files' => []]),
        };
    });
}

it('takes a recording from start to Drive', function (): void {
    connectDrive();
    $done = false;
    fakeDrive(function () use (&$done) {
        return $done ? Http::response(['id' => 'file-1']) : Http::response('', 308, ['Range' => 'bytes=0-1023']);
    });
    Sanctum::actingAs($this->mentor);

    $id = startRecording();
    $this->postJson("/api/v1/recordings/{$id}/upload")->assertOk()
        ->assertJsonPath('data', ['status' => 'recording', 'upload_url' => UPLOAD_URL, 'uploaded_bytes' => 0]);

    // {root} / {organization} / {year} / {month}, a file name Drive and Windows accept, and CORS for the web app.
    Http::assertSent(fn ($request) => $request->method() === 'POST' && ($request['name'] ?? null) === 'Masar Bootcamp' && $request['parents'] === ['folder-1']);
    Http::assertSent(fn ($request) => str_contains($request->url(), 'uploadType=resumable')
        && $request->method() === 'POST'
        && $request['parents'] === ['folder-4']
        && preg_match('/^Studio A B \d{4}-\d\d-\d\d \d\d-\d\d \([0-9a-f]{12}\)\.webm$/', $request['name']) === 1
        && $request['appProperties'] === ['cirvo_recording' => $id]
        && $request->hasHeader('Origin', config('app.frontend_url')));

    $guest = fake()->uuid();
    $this->postJson("/api/v1/recordings/{$id}/finish", ['duration_seconds' => 65, 'size_bytes' => 3000, 'participant_ids' => [$this->mentor->id, $this->student->id, $guest]])
        ->assertOk()->assertJsonPath('data.status', 'pending');

    // Asked again: continues from what Drive has.
    $this->postJson("/api/v1/recordings/{$id}/upload")->assertOk()->assertJsonPath('data.status', 'uploading')->assertJsonPath('data.uploaded_bytes', 1024);
    $this->patchJson("/api/v1/recordings/{$id}/progress", ['uploaded_bytes' => 2048, 'status' => 'retrying', 'error' => 'network'])->assertOk()
        ->assertJsonPath('data.status', 'retrying')->assertJsonPath('data.attempts', 1);

    $done = true;
    $this->postJson("/api/v1/recordings/{$id}/upload")->assertOk()->assertJsonPath('data', ['status' => 'uploaded', 'upload_url' => null, 'uploaded_bytes' => 3000]);

    // Late reports change nothing, and it is not uploaded twice.
    $this->patchJson("/api/v1/recordings/{$id}/progress", ['uploaded_bytes' => 1, 'status' => 'failed'])->assertOk()->assertJsonPath('data.status', 'uploaded');
    $this->postJson("/api/v1/recordings/{$id}/upload")->assertOk()->assertJsonPath('data.status', 'uploaded');
    expect(Http::recorded(fn ($request) => str_contains($request->url(), 'uploadType=resumable') && $request->method() === 'POST'))->toHaveCount(1);

    Sanctum::actingAs($this->student);
    $this->getJson('/api/v1/recordings')->assertOk()
        ->assertJsonPath('data.0.title', 'Studio: A/B')
        ->assertJsonPath('data.0.host.name', $this->mentor->name)
        ->assertJsonPath('data.0.duration_seconds', 65)
        ->assertJsonPath('data.0.drive_url', 'https://drive.google.com/file/d/file-1/view')
        ->assertJsonPath('data.0.is_host', false)
        ->assertJsonMissingPath('data.0.upload_url');
});

it('waits as pending without a Drive, and marks why an upload failed', function (): void {
    Sanctum::actingAs($this->mentor);
    $id = startRecording();
    $this->postJson("/api/v1/recordings/{$id}/finish", ['duration_seconds' => 5, 'size_bytes' => 10, 'participant_ids' => []])->assertOk();
    $this->postJson("/api/v1/recordings/{$id}/upload")->assertStatus(409)->assertJsonPath('code', 'drive_not_connected');
    $this->getJson('/api/v1/recordings')->assertJsonPath('data.0.status', 'pending');

    $connection = connectDrive();
    Http::fake(['*' => Http::response(['error' => ['errors' => [['reason' => 'storageQuotaExceeded']]]], 403)]);
    $this->postJson("/api/v1/recordings/{$id}/upload")->assertStatus(409)->assertJsonPath('code', 'drive_full');
    $this->getJson('/api/v1/recordings')->assertJsonPath('data.0.status', 'failed')->assertJsonPath('data.0.error', 'drive_full');
    expect($connection->fresh()->status->value)->toBe('error');
});

it('notices that Google access was revoked', function (): void {
    $connection = connectDrive(['access_token_expires_at' => now()->subMinute()]);
    Http::fake(['oauth2.googleapis.com/token' => Http::response(['error' => 'invalid_grant'], 400)]);
    Sanctum::actingAs($this->mentor);

    $id = startRecording();
    $this->postJson("/api/v1/recordings/{$id}/upload")->assertStatus(409)->assertJsonPath('code', 'drive_revoked');
    expect($connection->fresh()->status->value)->toBe('expired');
    $this->postJson("/api/v1/recordings/{$id}/upload")->assertStatus(409)->assertJsonPath('code', 'drive_not_connected');
});

it('records only where the room allows it, and only by people who may', function (): void {
    $desks = $this->getJson('/api/v1/workspaces/hq/rooms')->json('data');
    $desks = collect($desks)->firstWhere('name', 'Desks');
    $this->putJson("/api/v1/workspaces/hq/rooms/{$desks['slug']}/rules", ['features' => ['recording' => true]])->assertOk();
    $this->postJson('/api/v1/recordings', ['room_id' => $desks['id'], 'mime_type' => 'video/webm'])->assertForbidden()->assertJsonPath('code', 'recording_not_allowed');

    $this->putJson("/api/v1/workspaces/hq/rooms/{$this->room['slug']}/rules", ['features' => ['recording' => false]])->assertOk();
    $this->postJson('/api/v1/recordings', ['room_id' => $this->room['id'], 'mime_type' => 'video/webm'])->assertForbidden();
    $this->postJson('/api/v1/recordings', ['room_id' => $this->room['id'], 'mime_type' => 'text/html'])->assertStatus(422);

    Sanctum::actingAs($this->student);
    $this->postJson('/api/v1/recordings', ['room_id' => $this->room['id'], 'mime_type' => 'video/webm'])->assertForbidden();
});

it('can record a room once it is made a meeting room', function (): void {
    $this->putJson('/api/v1/workspaces/hq/rooms/desks/rules', ['features' => ['recording' => true]])->assertOk();
    $desks = $this->patchJson('/api/v1/workspaces/hq/rooms/desks', ['type' => 'meeting'])->assertOk()->json('data');

    $this->postJson('/api/v1/recordings', ['room_id' => $desks['id'], 'mime_type' => 'video/webm'])->assertCreated();
});

it('shows people only recordings they were in, and lets only the host change one', function (): void {
    Sanctum::actingAs($this->mentor);
    $id = startRecording();

    Sanctum::actingAs($this->student);
    $this->getJson('/api/v1/recordings')->assertOk()->assertJsonCount(0, 'data');

    Sanctum::actingAs($this->admin);
    $this->getJson('/api/v1/recordings')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.waiting_for_host', false);
    $this->postJson("/api/v1/recordings/{$id}/upload")->assertNotFound();
    $this->postJson("/api/v1/recordings/{$id}/finish", ['duration_seconds' => 1, 'size_bytes' => 1, 'participant_ids' => []])->assertNotFound();
    $this->patchJson("/api/v1/recordings/{$id}/progress", ['uploaded_bytes' => 1])->assertNotFound();

    $this->travel(Recording::QUIET_MINUTES + 1)->minutes();
    $this->getJson('/api/v1/recordings')->assertJsonPath('data.0.waiting_for_host', true);

    [, $stranger] = ownedOrganization(['slug' => 'other']);
    Sanctum::actingAs($stranger);
    $this->withHeader('X-Organization', 'other')->getJson('/api/v1/recordings')->assertOk()->assertJsonCount(0, 'data');
    $this->postJson("/api/v1/recordings/{$id}/upload")->assertNotFound();
});

it('tells the world server who may record and where', function (): void {
    config(['services.world.ticket_secret' => str_repeat('s', 40), 'services.world.service_key' => 'key']);
    $claims = fn () => json_decode((string) base64_decode(strtr(explode('.', (string) $this->postJson('/api/v1/workspaces/hq/world/ticket')->json('data.ticket'))[1], '-_', '+/')), true);
    expect($claims()['record'])->toBeTrue();
    Sanctum::actingAs($this->student);
    expect($claims()['record'])->toBeFalse();

    $rooms = collect($this->getJson('/api/v1/workspaces/hq/world')->json('data.rooms'))->keyBy('name');
    expect($rooms['Studio: A/B']['recording'])->toBeTrue()->and($rooms['Desks']['recording'])->toBeFalse();

    $workspace = $this->getJson('/api/v1/workspaces/hq/world')->json('data.workspace.id');
    $this->withToken('key')->getJson("/api/v1/internal/world/workspaces/{$workspace}")->assertOk()->assertJsonPath('data.recording_notice', true);
});
