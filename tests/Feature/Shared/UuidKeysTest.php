<?php

use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Str;

it('uses time-ordered UUIDv7 primary keys for users', function () {
    $user = User::factory()->create();

    expect(Str::isUuid($user->id))->toBeTrue()
        ->and($user->id[14])->toBe('7'); // version nibble
});

it('issues Sanctum tokens for UUID users', function () {
    $user = User::factory()->create();

    $token = $user->createToken('mobile');

    expect($token->accessToken->tokenable_id)->toBe($user->id);
});

it('assigns Spatie roles to UUID users inside an organization team', function () {
    $user = User::factory()->create();
    $organizationId = (string) Str::uuid7();

    setPermissionsTeamId($organizationId);
    Role::create(['name' => 'org_admin', 'guard_name' => 'web', 'organization_id' => $organizationId]);
    $user->assignRole('org_admin');

    expect($user->fresh()->hasRole('org_admin'))->toBeTrue();
});
