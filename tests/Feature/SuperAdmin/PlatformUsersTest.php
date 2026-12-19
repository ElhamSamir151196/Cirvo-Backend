<?php

use App\Models\User;
use App\Modules\Audit\Enums\AuditAction;
use App\Modules\Audit\Models\AuditLog;
use App\Modules\Organization\Enums\OrganizationRole;
use App\Modules\Organization\Models\Organization;
use App\Modules\SuperAdmin\Enums\PlatformAuditAction;
use App\Modules\SuperAdmin\Models\PlatformAuditLog;
use App\Shared\Enums\UserStatus;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    $this->superAdmin = User::factory()->create(['name' => 'Ops']);
    $this->superAdmin->forceFill(['is_super_admin' => true])->save();
});

it('lists accounts across companies with filters', function () {
    $academy = Organization::factory()->create(['name' => 'Bright Academy']);
    $other = Organization::factory()->create();
    memberOf($academy, OrganizationRole::Mentor, ['name' => 'Layla Mansour', 'phone' => '+201001234567']);
    memberOf($other, OrganizationRole::Student, ['name' => 'Omar Said', 'status' => UserStatus::Suspended]);
    Sanctum::actingAs($this->superAdmin);

    $this->getJson('/api/v1/platform/users')->assertOk()->assertJsonCount(3, 'data');

    $this->getJson('/api/v1/platform/users?filter[search]=layla')
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.phone', '+201001234567')
        ->assertJsonPath('data.0.organizations_count', 1);

    $this->getJson('/api/v1/platform/users?filter[status]=suspended')->assertJsonCount(1, 'data')->assertJsonPath('data.0.name', 'Omar Said');
    $this->getJson("/api/v1/platform/users?filter[organization]={$academy->slug}")->assertJsonCount(1, 'data');
    $this->getJson('/api/v1/platform/users?filter[super_admin]=1')->assertJsonCount(1, 'data')->assertJsonPath('data.0.name', 'Ops');
});

it('shows an account with its companies, roles and devices', function () {
    $academy = Organization::factory()->create(['name' => 'Bright Academy']);
    $user = memberOf($academy, OrganizationRole::Mentor);
    $user->createToken('Chrome on Windows');
    Sanctum::actingAs($this->superAdmin);

    $this->getJson("/api/v1/platform/users/{$user->id}")
        ->assertOk()
        ->assertJsonPath('data.memberships.0.organization.name', 'Bright Academy')
        ->assertJsonPath('data.memberships.0.role', 'mentor')
        ->assertJsonPath('data.memberships.0.status', 'active')
        ->assertJsonPath('data.sessions.0.device_name', 'Chrome on Windows');

    $this->getJson('/api/v1/platform/users/not-a-uuid')->assertNotFound();
});

it('suspends an account, signs it out everywhere and blocks sign in', function () {
    $user = memberOf(Organization::factory()->create(), OrganizationRole::Student, ['phone' => '+201001234567', 'password' => 'password']);
    $user->createToken('Phone');
    Sanctum::actingAs($this->superAdmin);

    $this->postJson("/api/v1/platform/users/{$user->id}/suspend", ['reason' => 'Abuse report'])
        ->assertOk()
        ->assertJsonPath('data.status', 'suspended')
        ->assertJsonPath('data.suspension_reason', 'Abuse report');

    expect($user->tokens()->count())->toBe(0)
        ->and(PlatformAuditLog::query()->sole())
        ->action->toBe(PlatformAuditAction::UserSuspended)
        ->target_user_id->toBe($user->id);

    $this->app['auth']->forgetGuards();
    $this->postJson('/api/v1/auth/login', ['phone' => '01001234567', 'password' => 'password'])->assertForbidden();

    Sanctum::actingAs($this->superAdmin);
    $this->postJson("/api/v1/platform/users/{$user->id}/reactivate")->assertOk()->assertJsonPath('data.status', 'active');

    $this->app['auth']->forgetGuards();
    $this->postJson('/api/v1/auth/login', ['phone' => '01001234567', 'password' => 'password'])->assertOk();
});

it('refuses to suspend yourself or change an account in the wrong state', function () {
    $user = User::factory()->create();
    Sanctum::actingAs($this->superAdmin);

    $this->postJson("/api/v1/platform/users/{$this->superAdmin->id}/suspend", ['reason' => 'Testing'])
        ->assertStatus(409)->assertJsonPath('code', 'invalid_status_change');
    $this->postJson("/api/v1/platform/users/{$user->id}/reactivate")
        ->assertStatus(409)->assertJsonPath('code', 'invalid_status_change');
    expect($this->superAdmin->fresh()->status)->toBe(UserStatus::Active);
});

it('signs an account out of every device', function () {
    $user = User::factory()->create();
    $user->createToken('Phone');
    $user->createToken('Laptop');
    Sanctum::actingAs($this->superAdmin);

    $this->postJson("/api/v1/platform/users/{$user->id}/revoke-sessions")
        ->assertOk()
        ->assertJsonPath('data.revoked', 2);

    expect($user->tokens()->count())->toBe(0)
        ->and(PlatformAuditLog::query()->sole()->action)->toBe(PlatformAuditAction::UserSessionsRevoked);
});

it('shows what a person did and what was done to them, in every company', function () {
    $academy = Organization::factory()->create(['name' => 'Bright Academy']);
    $other = Organization::factory()->create(['name' => 'Other Co']);
    $user = memberOf($academy, OrganizationRole::Mentor);
    $membership = $user->memberships()->sole();

    AuditLog::query()->create(['organization_id' => $academy->id, 'actor_id' => $user->id, 'actor_name' => $user->name, 'action' => AuditAction::TeamCreated]);
    AuditLog::query()->create(['organization_id' => $other->id, 'action' => AuditAction::MemberSuspended, 'subject_type' => $membership->getMorphClass(), 'subject_id' => $membership->id]);
    AuditLog::query()->create(['organization_id' => $academy->id, 'action' => AuditAction::TeamDeleted]);
    Sanctum::actingAs($this->superAdmin);

    $this->getJson("/api/v1/platform/users/{$user->id}/history")
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('data.0.organization.name', 'Other Co')
        ->assertJsonPath('data.1.action', 'team.created');

    expect(PlatformAuditLog::query()->sole()->action)->toBe(PlatformAuditAction::UserHistoryViewed);
});

it('keeps account control closed to company admins', function () {
    $organization = Organization::factory()->create();
    $admin = memberOf($organization, OrganizationRole::Admin);
    $student = memberOf($organization, OrganizationRole::Student);
    Sanctum::actingAs($admin);

    $this->getJson('/api/v1/platform/users')->assertForbidden();
    $this->postJson("/api/v1/platform/users/{$student->id}/suspend", ['reason' => 'x x x'])->assertForbidden();
    expect($student->fresh()->status)->toBe(UserStatus::Active);
});
