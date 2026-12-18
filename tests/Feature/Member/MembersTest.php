<?php

use App\Modules\Audit\Models\AuditLog;
use App\Modules\Member\Models\Team;
use App\Modules\Organization\Enums\MemberStatus;
use App\Modules\Organization\Enums\OrganizationRole;
use App\Modules\Organization\Models\Organization;
use App\Modules\Organization\Models\OrganizationMember;
use App\Modules\Organization\Support\PermissionTeam;
use App\Shared\Tenancy\TenantContext;
use Laravel\Sanctum\Sanctum;

function membershipOf(Organization $organization, $user): OrganizationMember
{
    return OrganizationMember::query()->where('organization_id', $organization->id)->where('user_id', $user->id)->firstOrFail();
}

function teamIn(Organization $organization, string $name): Team
{
    return app(TenantContext::class)->runAs($organization->id, fn () => Team::query()->create(['name' => $name]));
}

it('lists members with role, team and header counters', function () {
    [$organization, $owner] = ownedOrganization();
    $frontend = teamIn($organization, 'Frontend');
    $mentor = memberOf($organization, OrganizationRole::Mentor, ['name' => 'Layla Mansour']);
    $student = memberOf($organization, OrganizationRole::Student, ['name' => 'Omar Haddad']);
    membershipOf($organization, $student)->update(['team_id' => $frontend->id]);
    Sanctum::actingAs($owner);

    $response = $this->getJson('/api/v1/members')->assertOk();

    expect($response->json('meta.counts'))->toMatchArray(['all' => 3, 'admins' => 1, 'mentors' => 1, 'students' => 1, 'teams' => 1]);
    expect(collect($response->json('data'))->firstWhere('user.id', $student->id))
        ->toMatchArray(['role' => 'student', 'status' => 'active', 'is_owner' => false, 'is_you' => false])
        ->and(collect($response->json('data'))->firstWhere('user.id', $student->id)['team']['slug'])->toBe('frontend');
    expect(collect($response->json('data'))->firstWhere('user.id', $owner->id))->toMatchArray(['is_owner' => true, 'is_you' => true]);
    expect($response->json('meta.pagination.total'))->toBe(3);
    expect($mentor)->not->toBeNull();
});

it('filters members by role, team and search, and sorts by name', function () {
    [$organization, $owner] = ownedOrganization();
    $backend = teamIn($organization, 'Backend');
    memberOf($organization, OrganizationRole::Mentor, ['name' => 'Zeina Mentor']);
    $amr = memberOf($organization, OrganizationRole::Student, ['name' => 'Amr Student', 'phone' => '+201005550101']);
    memberOf($organization, OrganizationRole::Student, ['name' => 'Bassem Student']);
    membershipOf($organization, $amr)->update(['team_id' => $backend->id]);
    Sanctum::actingAs($owner);

    $names = fn (string $query) => collect($this->getJson('/api/v1/members?'.$query)->assertOk()->json('data'))->pluck('user.name')->all();

    expect($names('filter[role]=student'))->toBe(['Amr Student', 'Bassem Student'])
        ->and($names('filter[role]=student&sort=-name'))->toBe(['Bassem Student', 'Amr Student'])
        ->and($names('filter[team]=backend'))->toBe(['Amr Student'])
        ->and($names('filter[search]=zei'))->toBe(['Zeina Mentor'])
        ->and($names('filter[search]=5550101'))->toBe(['Amr Student']);
});

it('never shows or touches members of another organization', function () {
    [$mine, $owner] = ownedOrganization();
    [$other] = ownedOrganization();
    $stranger = memberOf($other, OrganizationRole::Student);
    $strangerMembership = membershipOf($other, $stranger);
    Sanctum::actingAs($owner);

    $ids = collect($this->getJson('/api/v1/members')->json('data'))->pluck('user.id');
    expect($ids)->not->toContain($stranger->id);

    $this->getJson('/api/v1/members/'.$strangerMembership->id)->assertNotFound();
    $this->patchJson('/api/v1/members/'.$strangerMembership->id, ['role' => 'admin'])->assertNotFound();
    $this->deleteJson('/api/v1/members/'.$strangerMembership->id)->assertNotFound();
    expect($strangerMembership->fresh())->not->toBeNull();
});

it('forbids mentors and students from listing or managing members', function () {
    [$organization] = ownedOrganization();
    $mentor = memberOf($organization, OrganizationRole::Mentor);
    $student = memberOf($organization, OrganizationRole::Student);
    $target = membershipOf($organization, $student);

    Sanctum::actingAs($mentor);
    $this->getJson('/api/v1/members')->assertForbidden();
    $this->patchJson('/api/v1/members/'.$target->id, ['role' => 'admin'])->assertForbidden();

    Sanctum::actingAs($student);
    $this->getJson('/api/v1/members')->assertForbidden();
    $this->patchJson('/api/v1/members/'.$target->id, ['role' => 'admin'])->assertForbidden();
});

it('changes role and team, and writes the audit log', function () {
    [$organization, $owner] = ownedOrganization();
    $team = teamIn($organization, 'UI/UX');
    $student = memberOf($organization, OrganizationRole::Student, ['name' => 'Layla Mansour']);
    $membership = membershipOf($organization, $student);
    Sanctum::actingAs($owner);

    $this->patchJson('/api/v1/members/'.$membership->id, ['role' => 'mentor', 'team_id' => $team->id])
        ->assertOk()
        ->assertJsonPath('data.role', 'mentor')
        ->assertJsonPath('data.team.name', 'UI/UX');

    expect(PermissionTeam::run($organization->id, fn () => $student->fresh()->getRoleNames()->all()))->toBe(['mentor']);

    $logs = AuditLog::query()->withoutGlobalScopes()->where('organization_id', $organization->id)->orderBy('id')->get();
    expect($logs->pluck('action.value')->all())->toBe(['member.role_changed', 'member.team_changed'])
        ->and($logs[0]->before)->toBe(['role' => 'student'])
        ->and($logs[0]->after)->toBe(['role' => 'mentor'])
        ->and($logs[0]->actor_id)->toBe($owner->id)
        ->and($logs[0]->subject_label)->toBe('Layla Mansour');

    // team_id: null removes the team.
    $this->patchJson('/api/v1/members/'.$membership->id, ['team_id' => null])->assertOk()->assertJsonPath('data.team', null);
});

it('rejects a team from another organization', function () {
    [$organization, $owner] = ownedOrganization();
    [$other] = ownedOrganization();
    $foreignTeam = teamIn($other, 'Theirs');
    $membership = membershipOf($organization, memberOf($organization));
    Sanctum::actingAs($owner);

    $this->patchJson('/api/v1/members/'.$membership->id, ['team_id' => $foreignTeam->id])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('team_id');
});

it('does not let an admin change their own membership or the owner', function () {
    [$organization, $owner] = ownedOrganization();
    $admin = memberOf($organization, OrganizationRole::Admin);
    Sanctum::actingAs($admin);

    $this->patchJson('/api/v1/members/'.membershipOf($organization, $admin)->id, ['role' => 'student'])
        ->assertForbidden()
        ->assertJsonPath('code', 'cannot_manage_self')
        ->assertJsonPath('message', __('api.members.cannot_manage_self'));

    $this->postJson('/api/v1/members/'.membershipOf($organization, $owner)->id.'/suspend')
        ->assertForbidden()
        ->assertJsonPath('code', 'cannot_manage_owner')
        ->assertJsonPath('message', __('api.members.cannot_manage_owner'));
});

it('suspends and reactivates a member; a suspended member cannot enter the organization', function () {
    [$organization, $owner] = ownedOrganization();
    $student = memberOf($organization);
    $membership = membershipOf($organization, $student);

    Sanctum::actingAs($owner);
    $this->postJson('/api/v1/members/'.$membership->id.'/suspend', ['reason' => 'Left the program'])
        ->assertOk()->assertJsonPath('data.status', 'suspended');

    Sanctum::actingAs($student);
    $this->getJson('/api/v1/members')->assertForbidden()->assertJsonPath('code', 'organization_access_denied');

    Sanctum::actingAs($owner);
    $this->postJson('/api/v1/members/'.$membership->id.'/reactivate')->assertOk()->assertJsonPath('data.status', 'active');

    $log = AuditLog::query()->withoutGlobalScopes()->where('action', 'member.suspended')->firstOrFail();
    expect($log->reason)->toBe('Left the program');
});

it('removes a member from the organization but keeps the account and other memberships', function () {
    [$organization, $owner] = ownedOrganization();
    [$other] = ownedOrganization();
    $student = memberOf($organization);
    memberOf($other, OrganizationRole::Mentor, $student);
    Sanctum::actingAs($owner);

    $this->deleteJson('/api/v1/members/'.membershipOf($organization, $student)->id)->assertOk();

    expect(OrganizationMember::query()->where('user_id', $student->id)->pluck('organization_id')->all())->toBe([$other->id])
        ->and(PermissionTeam::run($organization->id, fn () => $student->fresh()->getRoleNames()->all()))->toBe([])
        ->and(PermissionTeam::run($other->id, fn () => $student->fresh()->getRoleNames()->all()))->toBe(['mentor']);
});

it('revokes all sessions of a member', function () {
    [$organization, $owner] = ownedOrganization();
    $student = memberOf($organization);
    $student->createToken('Phone');
    $student->createToken('Laptop');
    Sanctum::actingAs($owner);

    $this->deleteJson('/api/v1/members/'.membershipOf($organization, $student)->id.'/sessions')
        ->assertOk()
        ->assertJsonPath('data.revoked', 2);

    expect($student->tokens()->count())->toBe(0);
});

it('rejects a non-uuid member id with 404', function () {
    [, $owner] = ownedOrganization();
    Sanctum::actingAs($owner);

    $this->getJson('/api/v1/members/not-a-uuid')->assertNotFound();
});

it('keeps suspended members in the list with their status', function () {
    [$organization, $owner] = ownedOrganization();
    memberOf($organization, OrganizationRole::Student, [], MemberStatus::Suspended);
    Sanctum::actingAs($owner);

    $this->getJson('/api/v1/members?filter[status]=suspended')->assertOk()->assertJsonCount(1, 'data');
});
