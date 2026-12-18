<?php

use App\Models\User;
use App\Modules\Organization\Enums\MemberStatus;
use App\Modules\Organization\Enums\OrganizationRole;
use App\Modules\Organization\Models\Organization;
use App\Modules\Organization\Support\PermissionTeam;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test case binding
|--------------------------------------------------------------------------
|
| Feature tests boot the full Laravel app and run every test inside a
| database transaction that is rolled back afterwards (RefreshDatabase).
| Unit tests stay framework-free and fast.
|
*/

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

/*
|--------------------------------------------------------------------------
| Helpers
|--------------------------------------------------------------------------
*/

/**
 * Creates a user who is a member of $organization with $role.
 *
 * @param  array<string, mixed>|User  $attributes  attributes for a new user, or an existing user
 */
function memberOf(
    Organization $organization,
    OrganizationRole $role = OrganizationRole::Student,
    array|User $attributes = [],
    MemberStatus $status = MemberStatus::Active,
): User {
    $user = $attributes instanceof User ? $attributes : User::factory()->create($attributes);

    $organization->memberships()->create([
        'user_id' => $user->id,
        'status' => $status,
        'joined_at' => now(),
    ]);

    PermissionTeam::run(
        $organization->id,
        fn () => $user->assignRole($role->value),
        $user,
    );

    return $user;
}

/**
 * An active organization whose owner is its admin (like a company right after approval).
 *
 * @return array{0: Organization, 1: User}
 */
function ownedOrganization(array $attributes = []): array
{
    $organization = Organization::factory()->create($attributes);
    $owner = memberOf($organization, OrganizationRole::Admin);
    $organization->forceFill(['owner_id' => $owner->id])->save();

    return [$organization, $owner];
}
