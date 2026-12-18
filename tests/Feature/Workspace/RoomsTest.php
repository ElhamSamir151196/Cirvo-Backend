<?php

use App\Modules\Audit\Models\AuditLog;
use App\Modules\Organization\Enums\OrganizationRole;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    [$this->organization, $this->owner] = ownedOrganization(['name' => 'Acme']);
    Sanctum::actingAs($this->owner);
    $this->getJson('/api/v1/workspaces')->assertOk();
});

it('creates rooms with default features and slugs unique per workspace', function () {
    $this->postJson('/api/v1/workspaces/acme/rooms', ['name' => 'Studio A', 'color' => 'purple'])
        ->assertCreated()
        ->assertJsonPath('data.slug', 'studio-a')
        ->assertJsonPath('data.is_private', false)
        // jsonb doesn't keep key order: compare as a set, not position by position.
        ->assertJson(['data' => ['features' => ['microphone' => true, 'camera' => true, 'screen_share' => true, 'recording' => false]]])
        ->assertJsonPath('data.can_enter', true);

    $this->postJson('/api/v1/workspaces/acme/rooms', ['name' => 'Studio A'])->assertUnprocessable()->assertJsonValidationErrors('name');
    $this->postJson('/api/v1/workspaces/acme/rooms', ['name' => 'Bad', 'color' => 'pink'])->assertJsonValidationErrors('color');

    // Same room name in another workspace is fine.
    $this->postJson('/api/v1/workspaces', ['name' => 'Annex'])->assertCreated();
    $this->postJson('/api/v1/workspaces/annex/rooms', ['name' => 'Studio A'])->assertCreated()->assertJsonPath('data.slug', 'studio-a');

    $this->getJson('/api/v1/workspaces/acme/rooms')->assertJsonCount(2, 'data');
});

it('saves access rules and audits only what changed', function () {
    $this->postJson('/api/v1/workspaces/acme/rooms', ['name' => 'Focus room'])->assertCreated();

    $this->putJson('/api/v1/workspaces/acme/rooms/focus-room/rules', [
        'is_private' => true,
        'features' => ['microphone' => false, 'recording' => true],
    ])
        ->assertOk()
        ->assertJsonPath('data.is_private', true)
        ->assertJsonPath('data.features.microphone', false)
        ->assertJsonPath('data.features.camera', true)
        ->assertJsonPath('data.features.recording', true);

    $this->putJson('/api/v1/workspaces/acme/rooms/focus-room/rules', ['features' => ['teleport' => true]])
        ->assertUnprocessable();

    $log = AuditLog::query()->withoutGlobalScopes()->where('action', 'room.rules_changed')->sole();
    expect($log->before)->toEqual(['private' => false, 'microphone' => true, 'recording' => false])
        ->and($log->after)->toEqual(['private' => true, 'microphone' => false, 'recording' => true]);
});

it('lets into a private room only admins and listed members', function () {
    $mentor = memberOf($this->organization, OrganizationRole::Mentor);
    $student = memberOf($this->organization);
    $outsider = memberOf(ownedOrganization()[0]);

    $this->postJson('/api/v1/workspaces/acme/rooms', ['name' => 'Focus room', 'is_private' => true])->assertCreated();

    $this->putJson('/api/v1/workspaces/acme/rooms/focus-room/members', ['user_ids' => [$outsider->id]])
        ->assertUnprocessable()->assertJsonValidationErrors('user_ids.0');
    $this->putJson('/api/v1/workspaces/acme/rooms/focus-room/members', ['user_ids' => [$mentor->id]])
        ->assertOk()->assertJsonPath('data.members.0.id', $mentor->id);

    Sanctum::actingAs($mentor);
    $this->getJson('/api/v1/workspaces/acme/rooms/focus-room')->assertOk()->assertJsonPath('data.can_enter', true)->assertJsonMissingPath('data.members');

    Sanctum::actingAs($student);
    $rooms = collect($this->getJson('/api/v1/workspaces/acme/rooms')->json('data'))->keyBy('slug');
    expect($rooms['focus-room']['can_enter'])->toBeFalse()
        ->and($rooms['lobby']['can_enter'])->toBeTrue();

    $this->putJson('/api/v1/workspaces/acme/rooms/focus-room/members', ['user_ids' => [$student->id]])->assertForbidden();

    expect(AuditLog::query()->withoutGlobalScopes()->where('action', 'room.members_changed')->sole()->after)
        ->toEqual(['added' => 1, 'removed' => 0]);
});

it('never resolves another company\'s room, even with a matching slug', function () {
    [, $otherOwner] = ownedOrganization(['name' => 'Other']);
    Sanctum::actingAs($otherOwner);
    $this->getJson('/api/v1/workspaces')->assertOk();
    $this->postJson('/api/v1/workspaces/other/rooms', ['name' => 'Secret'])->assertCreated();

    Sanctum::actingAs($this->owner);
    $this->getJson('/api/v1/workspaces/other/rooms')->assertNotFound();
    $this->getJson('/api/v1/workspaces/acme/rooms/secret')->assertNotFound();
    $this->deleteJson('/api/v1/workspaces/other/rooms/secret')->assertNotFound();
});

it('deletes a room', function () {
    $this->postJson('/api/v1/workspaces/acme/rooms', ['name' => 'Lounge'])->assertCreated();
    $this->deleteJson('/api/v1/workspaces/acme/rooms/lounge')->assertOk();
    $this->getJson('/api/v1/workspaces/acme/rooms/lounge')->assertNotFound();
});
