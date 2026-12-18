<?php

use App\Models\User;
use App\Modules\Audit\Models\AuditLog;
use App\Modules\Organization\Enums\OrganizationRole;
use App\Modules\Organization\Models\Organization;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;

function tiledMap(int $width = 40, int $height = 30): array
{
    return [
        'orientation' => 'orthogonal',
        'width' => $width,
        'height' => $height,
        'tilewidth' => 32,
        'tileheight' => 32,
        'layers' => [
            ['name' => 'floor', 'type' => 'tilelayer', 'data' => array_fill(0, $width * $height, 1)],
            ['name' => 'zones', 'type' => 'objectgroup', 'objects' => []],
        ],
        'tilesets' => [],
    ];
}

it('gives a newly approved company its first office: a default workspace with a Lobby', function () {
    Queue::fake();
    $organization = Organization::factory()->pending()->create(['name' => 'Masar HQ']);
    $owner = memberOf($organization, OrganizationRole::Admin);
    $organization->forceFill(['owner_id' => $owner->id])->save();
    $platform = User::factory()->create();
    $platform->forceFill(['is_super_admin' => true])->save();

    Sanctum::actingAs($platform);
    $this->postJson("/api/v1/platform/organizations/{$organization->slug}/approve")->assertOk();

    Sanctum::actingAs($owner);
    $this->getJson('/api/v1/workspaces')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.slug', 'masar-hq')
        ->assertJsonPath('data.0.is_default', true)
        ->assertJsonPath('data.0.rooms_count', 1);

    $this->getJson('/api/v1/workspaces/masar-hq/rooms')->assertJsonPath('data.0.name', 'Lobby');
});

it('creates the default office on first visit for companies approved earlier', function () {
    [, $owner] = ownedOrganization(['name' => 'Old Co']);

    Sanctum::actingAs($owner);
    $this->getJson('/api/v1/workspaces')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.slug', 'old-co');
    $this->getJson('/api/v1/workspaces')->assertJsonCount(1, 'data');
});

it('manages workspaces with slugs unique per organization, audited, and protects the default one', function () {
    [$organization, $owner] = ownedOrganization(['name' => 'Acme']);
    [, $otherOwner] = ownedOrganization();

    Sanctum::actingAs($otherOwner);
    $this->postJson('/api/v1/workspaces', ['name' => 'Studio'])->assertCreated()->assertJsonPath('data.slug', 'studio');

    Sanctum::actingAs($owner);
    $this->getJson('/api/v1/workspaces')->assertOk();
    $this->postJson('/api/v1/workspaces', ['name' => 'Studio'])->assertCreated()->assertJsonPath('data.slug', 'studio');
    $this->postJson('/api/v1/workspaces', ['name' => 'Studio'])->assertUnprocessable()->assertJsonValidationErrors('name');

    $this->patchJson('/api/v1/workspaces/studio', ['name' => 'Design Studio'])
        ->assertOk()->assertJsonPath('data.name', 'Design Studio')->assertJsonPath('data.slug', 'studio');

    $this->deleteJson('/api/v1/workspaces/acme')->assertConflict()->assertJsonPath('code', 'workspace_protected');
    $this->deleteJson('/api/v1/workspaces/studio')->assertOk();

    expect(AuditLog::query()->withoutGlobalScopes()->where('organization_id', $organization->id)->pluck('action')->map->value->all())
        ->toContain('workspace.created', 'workspace.updated', 'workspace.deleted');

    // The other company's "studio" is untouched and invisible here.
    $this->getJson('/api/v1/workspaces/studio')->assertNotFound();
    Sanctum::actingAs($otherOwner);
    $this->getJson('/api/v1/workspaces/studio')->assertOk();
});

it('stores a validated Tiled map and keeps room areas inside it', function () {
    [, $owner] = ownedOrganization(['name' => 'Acme']);
    Sanctum::actingAs($owner);
    $this->getJson('/api/v1/workspaces')->assertOk();

    $this->putJson('/api/v1/workspaces/acme/map', ['map' => [...tiledMap(), 'orientation' => 'isometric']])
        ->assertUnprocessable()->assertJsonValidationErrors('map.orientation');
    $this->putJson('/api/v1/workspaces/acme/map', ['map' => tiledMap(300, 30)])
        ->assertUnprocessable()->assertJsonValidationErrors('map.width');

    $this->putJson('/api/v1/workspaces/acme/map', ['map' => tiledMap()])
        ->assertOk()
        ->assertJsonPath('data.map', ['width' => 40, 'height' => 30, 'tile_size' => 32]);
    $this->getJson('/api/v1/workspaces/acme/map')->assertJsonPath('data.map.layers.1.name', 'zones');

    $this->patchJson('/api/v1/workspaces/acme/rooms/lobby', ['area' => ['x' => 35, 'y' => 0, 'width' => 10, 'height' => 5]])
        ->assertUnprocessable()->assertJsonValidationErrors('area');
    $this->patchJson('/api/v1/workspaces/acme/rooms/lobby', ['area' => ['x' => 0, 'y' => 0, 'width' => 10, 'height' => 5]])
        ->assertOk()->assertJsonPath('data.area.width', 10);
});

it('lets students see workspaces but not manage them', function () {
    [$organization] = ownedOrganization(['name' => 'Acme']);
    $student = memberOf($organization);

    Sanctum::actingAs($student);
    $this->getJson('/api/v1/workspaces')->assertOk()->assertJsonCount(1, 'data');
    $this->postJson('/api/v1/workspaces', ['name' => 'Mine'])->assertForbidden();
    $this->putJson('/api/v1/workspaces/acme/map', ['map' => tiledMap()])->assertForbidden();
    $this->postJson('/api/v1/workspaces/acme/rooms', ['name' => 'Mine'])->assertForbidden();
});
