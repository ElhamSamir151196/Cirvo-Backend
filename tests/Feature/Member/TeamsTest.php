<?php

use App\Modules\Audit\Models\AuditLog;
use App\Modules\Organization\Enums\OrganizationRole;
use App\Modules\Organization\Models\OrganizationMember;
use Laravel\Sanctum\Sanctum;

it('creates, renames and deletes teams with slugs unique per organization', function () {
    [$organization, $owner] = ownedOrganization();
    [, $otherOwner] = ownedOrganization();

    Sanctum::actingAs($otherOwner);
    $this->postJson('/api/v1/teams', ['name' => 'Frontend'])->assertCreated()->assertJsonPath('data.slug', 'frontend');

    Sanctum::actingAs($owner);
    $this->postJson('/api/v1/teams', ['name' => 'Frontend'])->assertCreated()->assertJsonPath('data.slug', 'frontend');
    $this->postJson('/api/v1/teams', ['name' => 'Frontend'])->assertUnprocessable()->assertJsonValidationErrors('name');

    $this->patchJson('/api/v1/teams/frontend', ['name' => 'Web Frontend'])
        ->assertOk()
        ->assertJsonPath('data.name', 'Web Frontend')
        ->assertJsonPath('data.slug', 'frontend');

    $student = memberOf($organization);
    $membership = OrganizationMember::query()->where('user_id', $student->id)->firstOrFail();
    $this->patchJson('/api/v1/members/'.$membership->id, ['team_id' => $this->getJson('/api/v1/teams')->json('data.0.id')])->assertOk();
    $this->getJson('/api/v1/teams')->assertJsonPath('data.0.members_count', 1);

    $this->deleteJson('/api/v1/teams/frontend')->assertOk();
    expect($membership->fresh()->team_id)->toBeNull()
        ->and(AuditLog::query()->withoutGlobalScopes()->where('organization_id', $organization->id)->pluck('action')->map->value->all())
        ->toContain('team.created', 'team.renamed', 'team.deleted');

    // The other organization's team with the same slug is untouched.
    Sanctum::actingAs($otherOwner);
    $this->getJson('/api/v1/teams')->assertJsonCount(1, 'data');
});

it('lets only member managers change teams', function () {
    [$organization] = ownedOrganization();
    Sanctum::actingAs(memberOf($organization, OrganizationRole::Student));

    $this->postJson('/api/v1/teams', ['name' => 'Hackers'])->assertForbidden();
});
