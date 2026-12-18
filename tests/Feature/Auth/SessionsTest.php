<?php

use App\Models\PersonalAccessToken;
use App\Models\User;
use App\Modules\Organization\Models\Organization;

beforeEach(function () {
    $this->user = memberOf(Organization::factory()->create(), attributes: ['phone' => '+201001234567']);

    $this->signIn = fn (string $device) => $this->withHeader('User-Agent', 'Agent '.$device)
        ->postJson('/api/v1/auth/login', ['phone' => '01001234567', 'password' => 'password', 'device_name' => $device])
        ->json('data');
});

it('lists my devices and marks the current one', function () {
    $laptop = ($this->signIn)('Laptop');
    ($this->signIn)('Phone');

    $this->app['auth']->forgetGuards();
    $response = $this->withToken($laptop['token'])->getJson('/api/v1/auth/sessions')->assertOk();

    expect($response->json('data'))->toHaveCount(2)
        ->and(collect($response->json('data'))->firstWhere('is_current', true)['device_name'])->toBe('Laptop')
        ->and($response->json('data.0'))->not->toHaveKey('token');
});

it('signs out one device remotely', function () {
    $laptop = ($this->signIn)('Laptop');
    $phone = ($this->signIn)('Phone');

    $this->app['auth']->forgetGuards();
    $this->withToken($laptop['token'])->deleteJson('/api/v1/auth/sessions/'.$phone['session_id'])->assertOk();

    expect(PersonalAccessToken::query()->whereKey($phone['session_id'])->exists())->toBeFalse();
});

it('signs out all other devices', function () {
    $laptop = ($this->signIn)('Laptop');
    ($this->signIn)('Phone');
    ($this->signIn)('Tablet');

    $this->app['auth']->forgetGuards();
    $this->withToken($laptop['token'])->deleteJson('/api/v1/auth/sessions')
        ->assertOk()
        ->assertJsonPath('data.revoked', 2);

    expect($this->user->tokens()->pluck('id')->all())->toBe([$laptop['session_id']]);
});

it('cannot revoke another user\'s session', function () {
    $mine = ($this->signIn)('Laptop');
    $other = User::factory()->create()->createToken('Other')->accessToken;

    $this->app['auth']->forgetGuards();
    $this->withToken($mine['token'])->deleteJson('/api/v1/auth/sessions/'.$other->id)
        ->assertNotFound()
        ->assertJsonPath('code', 'not_found');

    expect(PersonalAccessToken::query()->whereKey($other->id)->exists())->toBeTrue();
});
