<?php

use App\Modules\Audit\Models\AuditLog;
use App\Modules\Organization\Enums\OrganizationRole;
use App\Modules\Recording\Models\DriveConnection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;

const DRIVE_SCOPE = 'openid email https://www.googleapis.com/auth/drive.file';

beforeEach(function (): void {
    config(['drive.drivers.google.client_id' => 'client', 'drive.drivers.google.client_secret' => 'secret', 'drive.redirect_url' => 'http://app.test/app/drive/callback']);
    [$this->organization, $this->admin] = ownedOrganization(['slug' => 'acme', 'name' => 'Masar Bootcamp']);
    $this->withHeader('X-Organization', 'acme');
    Sanctum::actingAs($this->admin);
});

function fakeGoogleConsent(string $email = 'ops@masar.test', string $scope = DRIVE_SCOPE): void
{
    Http::fake([
        'oauth2.googleapis.com/token' => Http::response([
            'access_token' => 'at-1', 'expires_in' => 3600, 'refresh_token' => 'rt-1', 'scope' => $scope,
            'id_token' => 'x.'.rtrim(strtr(base64_encode((string) json_encode(['email' => $email])), '+/', '-_'), '=').'.y',
        ]),
        'oauth2.googleapis.com/revoke' => Http::response([]),
        'www.googleapis.com/drive/v3/files*' => fn ($request) => Http::response($request->method() === 'GET' ? ['files' => []] : ['id' => 'folder-1']),
    ]);
}

function startedState(): string
{
    $url = test()->postJson('/api/v1/drive/connect')->assertOk()->json('data.url');
    parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

    return $query['state'];
}

it('connects the Drive of the organization and keeps its tokens encrypted', function (): void {
    fakeGoogleConsent();
    $url = $this->postJson('/api/v1/drive/connect')->assertOk()->json('data.url');
    parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

    expect($url)->toStartWith('https://accounts.google.com/')
        ->and($query)->toMatchArray(['client_id' => 'client', 'redirect_uri' => 'http://app.test/app/drive/callback', 'access_type' => 'offline', 'scope' => DRIVE_SCOPE]);

    $this->postJson('/api/v1/drive/callback', ['code' => 'c-1', 'state' => $query['state']])->assertOk()
        ->assertJsonPath('data.status', 'connected')
        ->assertJsonPath('data.email', 'ops@masar.test')
        ->assertJsonPath('data.folder', 'Cirvo Recordings / Masar Bootcamp');

    $stored = DB::table('drive_connections')->first();
    expect($stored->refresh_token)->not->toContain('rt-1')
        ->and(DriveConnection::query()->withoutGlobalScopes()->first()->refresh_token)->toBe('rt-1')
        ->and(AuditLog::query()->withoutGlobalScopes()->where('action', 'drive.connected')->exists())->toBeTrue();
});

it('accepts an answer once, and only from the admin who started', function (): void {
    fakeGoogleConsent();
    $other = memberOf($this->organization, OrganizationRole::Admin);

    $state = startedState();
    Sanctum::actingAs($other);
    $this->postJson('/api/v1/drive/callback', ['code' => 'c', 'state' => $state])->assertStatus(422)->assertJsonPath('code', 'drive_state_invalid');

    Sanctum::actingAs($this->admin);
    $state = startedState();
    $this->postJson('/api/v1/drive/callback', ['code' => 'c', 'state' => $state])->assertOk();
    $this->postJson('/api/v1/drive/callback', ['code' => 'c', 'state' => $state])->assertStatus(422);
});

it('refuses a consent without access to files', function (): void {
    fakeGoogleConsent(scope: 'openid email');

    $this->postJson('/api/v1/drive/callback', ['code' => 'c', 'state' => startedState()])->assertStatus(409)->assertJsonPath('code', 'drive_denied');
    expect(DriveConnection::query()->withoutGlobalScopes()->exists())->toBeFalse();
});

it('changes the folder and disconnects', function (): void {
    fakeGoogleConsent();
    $this->patchJson('/api/v1/drive', ['folder' => 'Sessions'])->assertStatus(409)->assertJsonPath('code', 'drive_not_connected');
    $this->postJson('/api/v1/drive/callback', ['code' => 'c', 'state' => startedState()])->assertOk();

    $this->patchJson('/api/v1/drive', ['folder' => "Sara's sessions"])->assertOk()->assertJsonPath('data.folder_name', "Sara's sessions");
    Http::assertSent(fn ($request) => $request->method() === 'GET' && str_contains((string) $request['q'], "name = 'Sara\\'s sessions'"));

    $this->deleteJson('/api/v1/drive')->assertOk()->assertJsonPath('data.status', null);
    Http::assertSent(fn ($request) => $request->url() === 'https://oauth2.googleapis.com/revoke' && $request['token'] === 'rt-1');
    expect(DriveConnection::query()->withoutGlobalScopes()->exists())->toBeFalse();
});

it('says when Google is not set up', function (): void {
    config(['drive.drivers.google.client_id' => null]);

    $this->getJson('/api/v1/drive')->assertOk()->assertJsonPath('data.available', false);
    $this->postJson('/api/v1/drive/connect')->assertStatus(503)->assertJsonPath('code', 'drive_not_configured');
});

it('is managed by admins only; others see the state without the account', function (): void {
    fakeGoogleConsent();
    $this->postJson('/api/v1/drive/callback', ['code' => 'c', 'state' => startedState()])->assertOk();

    Sanctum::actingAs(memberOf($this->organization, OrganizationRole::Mentor));
    $this->getJson('/api/v1/drive')->assertOk()->assertJsonPath('data.status', 'connected')->assertJsonMissingPath('data.email');
    $this->postJson('/api/v1/drive/connect')->assertForbidden();
    $this->patchJson('/api/v1/drive', ['folder' => 'x'])->assertForbidden();
    $this->deleteJson('/api/v1/drive')->assertForbidden();

    ownedOrganization(['slug' => 'other']);
    $this->withHeader('X-Organization', 'other')->getJson('/api/v1/drive')->assertForbidden();
});
