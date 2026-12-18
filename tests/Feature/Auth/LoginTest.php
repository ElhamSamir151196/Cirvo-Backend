<?php

use App\Models\User;
use App\Modules\Organization\Enums\MemberStatus;
use App\Modules\Organization\Enums\OrganizationRole;
use App\Modules\Organization\Models\Organization;
use App\Shared\Enums\UserStatus;

function login(array $overrides = []): array
{
    return array_merge(['phone' => '01001234567', 'password' => 'password', 'device_name' => 'Pest'], $overrides);
}

it('signs a member in and returns a token with roles and permissions per organization', function () {
    $organization = Organization::factory()->create(['name' => 'Bright Academy']);
    memberOf($organization, OrganizationRole::Mentor, ['phone' => '+201001234567']);

    $response = $this->postJson('/api/v1/auth/login', login());

    $response->assertOk()
        ->assertJsonPath('data.token_type', 'Bearer')
        ->assertJsonPath('data.user.phone', '+201001234567')
        ->assertJsonPath('data.user.is_super_admin', false)
        ->assertJsonPath('data.user.memberships.0.role', 'mentor')
        ->assertJsonPath('data.user.memberships.0.organization.slug', 'bright-academy')
        ->assertJsonPath('data.user.memberships.0.permissions', fn (array $p) => in_array('office.enter', $p) && ! in_array('members.manage', $p));

    $token = $response->json('data.token');

    $this->withToken($token)->getJson('/api/v1/auth/me')
        ->assertOk()
        ->assertJsonPath('data.memberships.0.role', 'mentor');

    expect(User::query()->first()->last_login_at)->not->toBeNull();
});

it('accepts the phone in any common format', function () {
    memberOf(Organization::factory()->create(), attributes: ['phone' => '+201001234567']);

    $this->postJson('/api/v1/auth/login', login(['phone' => '+20 100 123 4567']))->assertOk();
});

it('does not reveal whether a phone is registered', function () {
    memberOf(Organization::factory()->create(), attributes: ['phone' => '+201001234567']);

    $wrongPassword = $this->postJson('/api/v1/auth/login', login(['password' => 'wrong-one']));
    $unknownPhone = $this->postJson('/api/v1/auth/login', login(['phone' => '01009999999']));

    $wrongPassword->assertUnprocessable()->assertJsonPath('code', 'invalid_credentials');
    $unknownPhone->assertUnprocessable()->assertJsonPath('code', 'invalid_credentials');
    expect($wrongPassword->json('message'))->toBe($unknownPhone->json('message'));
});

it('rejects a registered user who belongs to no organization', function () {
    User::factory()->create(['phone' => '+201001234567']);

    $this->postJson('/api/v1/auth/login', login())->assertJsonPath('code', 'invalid_credentials');
});

it('explains why the company admin cannot sign in yet', function (string $state, string $code, string $text) {
    $organization = Organization::factory()->{$state}()->create(['name' => 'Bright Academy']);
    memberOf($organization, OrganizationRole::Admin, ['phone' => '+201001234567']);

    $this->postJson('/api/v1/auth/login', login())
        ->assertForbidden()
        ->assertJsonPath('code', $code)
        ->assertJsonPath('message', fn (string $m) => str_contains($m, 'Bright Academy') && str_contains($m, $text));
})->with([
    'pending' => ['pending', 'organization_pending', 'waiting for admin approval'],
    'rejected' => ['rejected', 'organization_rejected', "wasn't approved"],
    'suspended' => ['suspended', 'organization_suspended', 'suspended'],
]);

it('only tells the company status after a correct password', function () {
    memberOf(Organization::factory()->pending()->create(), attributes: ['phone' => '+201001234567']);

    $this->postJson('/api/v1/auth/login', login(['password' => 'wrong-one']))
        ->assertJsonPath('code', 'invalid_credentials');
});

it('blocks suspended accounts and suspended memberships', function () {
    $organization = Organization::factory()->create();
    memberOf($organization, attributes: ['phone' => '+201001234567', 'status' => UserStatus::Suspended]);
    memberOf($organization, attributes: ['phone' => '+201001234568'], status: MemberStatus::Suspended);

    $this->postJson('/api/v1/auth/login', login())->assertForbidden()->assertJsonPath('code', 'account_suspended');
    $this->postJson('/api/v1/auth/login', login(['phone' => '01001234568']))->assertForbidden()->assertJsonPath('code', 'account_suspended');
});

it('lets a user in when at least one of their organizations is active', function () {
    $user = memberOf(Organization::factory()->pending()->create(), attributes: ['phone' => '+201001234567']);
    memberOf(Organization::factory()->create(), OrganizationRole::Student, $user);

    $this->postJson('/api/v1/auth/login', login())->assertOk()->assertJsonCount(2, 'data.user.memberships');
});

it('lets a super admin in without any organization', function () {
    User::factory()->create(['phone' => '+201001234567'])->forceFill(['is_super_admin' => true])->save();

    $this->postJson('/api/v1/auth/login', login())->assertOk()->assertJsonPath('data.user.is_super_admin', true);
});

it('throttles repeated failed attempts on the same phone (brute-force protection)', function () {
    memberOf(Organization::factory()->create(), attributes: ['phone' => '+201001234567']);

    foreach (range(1, 5) as $ignored) {
        $this->postJson('/api/v1/auth/login', login(['password' => 'wrong-one']))->assertUnprocessable();
    }

    $this->postJson('/api/v1/auth/login', login())
        ->assertTooManyRequests()
        ->assertJsonPath('code', 'too_many_requests');
});

it('signs out the current device only', function () {
    memberOf(Organization::factory()->create(), attributes: ['phone' => '+201001234567']);
    $first = $this->postJson('/api/v1/auth/login', login())->json('data.token');
    $second = $this->postJson('/api/v1/auth/login', login(['device_name' => 'Phone']))->json('data.token');

    $this->withToken($first)->postJson('/api/v1/auth/logout')->assertOk();
    $this->app['auth']->forgetGuards();

    $this->withToken($first)->getJson('/api/v1/auth/me')->assertUnauthorized()->assertJsonPath('code', 'unauthenticated');
    $this->app['auth']->forgetGuards();
    $this->withToken($second)->getJson('/api/v1/auth/me')->assertOk();
});

it('requires a token for protected endpoints', function () {
    $this->getJson('/api/v1/auth/me')->assertUnauthorized()->assertJsonPath('code', 'unauthenticated');
});
