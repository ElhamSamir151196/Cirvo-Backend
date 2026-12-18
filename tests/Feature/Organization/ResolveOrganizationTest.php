<?php

use App\Models\User;
use App\Modules\Organization\Enums\MemberStatus;
use App\Modules\Organization\Enums\OrganizationRole;
use App\Modules\Organization\Models\Organization;
use App\Shared\Tenancy\TenantContext;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    // A throw-away tenant route, the same way real module routes will use the middleware.
    Route::middleware(['api', 'auth:sanctum', 'organization'])->get('/api/v1/_test/tenant', fn () => response()->json([
        'organization_id' => app(TenantContext::class)->id(),
        'role' => request()->user()->getRoleNames()->first(),
        'can_manage_members' => request()->user()->can('members.manage'),
    ]));
});

it('picks the only organization automatically and loads the role for it', function () {
    $organization = Organization::factory()->create();
    Sanctum::actingAs(memberOf($organization, OrganizationRole::Admin));

    $this->getJson('/api/v1/_test/tenant')
        ->assertOk()
        ->assertJson(['organization_id' => $organization->id, 'role' => 'admin', 'can_manage_members' => true]);
});

it('requires the X-Organization header when the user has several organizations', function () {
    $a = Organization::factory()->create();
    $b = Organization::factory()->create();
    $user = memberOf($a, OrganizationRole::Admin);
    memberOf($b, OrganizationRole::Student, $user);
    Sanctum::actingAs($user);

    $this->getJson('/api/v1/_test/tenant')->assertStatus(400)->assertJsonPath('code', 'organization_required');

    // By slug: student in B → no member management there.
    $this->withHeader('X-Organization', $b->slug)->getJson('/api/v1/_test/tenant')
        ->assertOk()
        ->assertJson(['organization_id' => $b->id, 'role' => 'student', 'can_manage_members' => false]);

    // By id: admin in A.
    $this->withHeader('X-Organization', $a->id)->getJson('/api/v1/_test/tenant')
        ->assertOk()
        ->assertJson(['organization_id' => $a->id, 'role' => 'admin', 'can_manage_members' => true]);
});

it('denies access to an organization the user does not belong to', function () {
    $mine = Organization::factory()->create();
    $other = Organization::factory()->create();
    Sanctum::actingAs(memberOf($mine));

    $this->withHeader('X-Organization', $other->slug)->getJson('/api/v1/_test/tenant')
        ->assertForbidden()
        ->assertJsonPath('code', 'organization_access_denied');
});

it('denies inactive organizations and suspended memberships', function () {
    Sanctum::actingAs(memberOf(Organization::factory()->pending()->create()));
    $this->getJson('/api/v1/_test/tenant')->assertForbidden();

    Sanctum::actingAs(memberOf(Organization::factory()->create(), status: MemberStatus::Suspended));
    $this->getJson('/api/v1/_test/tenant')->assertForbidden();
});

it('does not give a super admin access to customer organizations', function () {
    $organization = Organization::factory()->create();
    $admin = User::factory()->create();
    $admin->forceFill(['is_super_admin' => true])->save();
    Sanctum::actingAs($admin);

    $this->withHeader('X-Organization', $organization->slug)->getJson('/api/v1/_test/tenant')->assertForbidden();
});
