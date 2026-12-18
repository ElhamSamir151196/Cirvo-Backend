<?php

use App\Models\User;
use App\Modules\Organization\Enums\OrganizationStatus;
use App\Modules\Organization\Models\Organization;
use App\Modules\Organization\Support\PermissionTeam;
use Illuminate\Support\Facades\Hash;

function registrationPayload(array $overrides = []): array
{
    return array_merge([
        'company_name' => 'Test Academy',
        'name' => 'Ali Hassan',
        'phone' => '01112223334',
        'country_code' => 'EG',
        'password' => 'secret-pass-1',
        'password_confirmation' => 'secret-pass-1',
        'expected_students' => '21-50',
        'accept_terms' => true,
    ], $overrides);
}

it('registers a company as pending with its admin', function () {
    $response = $this->postJson('/api/v1/auth/register-company', registrationPayload());

    $response->assertCreated()
        ->assertJsonPath('success', true)
        ->assertJsonPath('data.name', 'Test Academy')
        ->assertJsonPath('data.slug', 'test-academy')
        ->assertJsonPath('data.status', 'pending')
        ->assertJsonMissingPath('data.token');

    $user = User::query()->where('phone', '+201112223334')->firstOrFail();
    $organization = Organization::query()->where('slug', 'test-academy')->firstOrFail();

    expect(Hash::check('secret-pass-1', $user->password))->toBeTrue()
        ->and($organization->status)->toBe(OrganizationStatus::Pending)
        ->and($organization->owner_id)->toBe($user->id)
        ->and($organization->terms_accepted_at)->not->toBeNull()
        ->and($organization->memberships()->where('user_id', $user->id)->exists())->toBeTrue()
        ->and(PermissionTeam::run($organization->id, fn () => $user->hasRole('admin'), $user))->toBeTrue();
});

it('normalizes the phone so every format maps to one account', function (string $typed) {
    $this->postJson('/api/v1/auth/register-company', registrationPayload(['phone' => $typed]))->assertCreated();

    expect(User::query()->value('phone'))->toBe('+201112223334');
})->with(['01112223334', '+20 111 222 3334', '00201112223334', '+201112223334']);

it('rejects a phone number that already has an account (unique across the platform)', function () {
    User::factory()->create(['phone' => '+201112223334']);

    $this->postJson('/api/v1/auth/register-company', registrationPayload(['phone' => '0111 222 3334']))
        ->assertUnprocessable()
        ->assertJsonPath('code', 'validation_error')
        ->assertJsonValidationErrors('phone');

    expect(Organization::query()->count())->toBe(0);
});

it('validates the registration form', function (array $overrides, string $field) {
    $this->postJson('/api/v1/auth/register-company', registrationPayload($overrides))
        ->assertUnprocessable()
        ->assertJsonValidationErrors($field);
})->with([
    'missing company' => [['company_name' => ''], 'company_name'],
    'invalid phone' => [['phone' => '123'], 'phone'],
    'short password' => [['password' => 'short', 'password_confirmation' => 'short'], 'password'],
    'password mismatch' => [['password_confirmation' => 'different-1'], 'password'],
    'unknown students range' => [['expected_students' => '7'], 'expected_students'],
    'terms not accepted' => [['accept_terms' => false], 'accept_terms'],
]);

it('returns validation messages in Arabic', function () {
    $this->withHeader('Accept-Language', 'ar')
        ->postJson('/api/v1/auth/register-company', registrationPayload(['company_name' => '']))
        ->assertUnprocessable()
        ->assertJsonPath('message', 'البيانات المدخلة غير صحيحة.')
        ->assertJsonPath('errors.company_name.0', fn (string $m) => str_contains($m, 'اسم الشركة'));
});

it('gives each company a unique slug', function () {
    Organization::factory()->create(['name' => 'Test Academy']);

    $this->postJson('/api/v1/auth/register-company', registrationPayload())
        ->assertCreated()
        ->assertJsonPath('data.slug', 'test-academy-2');
});
