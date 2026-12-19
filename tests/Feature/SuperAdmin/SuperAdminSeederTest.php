<?php

use App\Models\User;
use Database\Seeders\SuperAdminSeeder;
use Illuminate\Support\Facades\Hash;

function seedSuperAdmin(?string $phone, ?string $password, string $name = 'Platform Admin'): void
{
    config([
        'platform.super_admin.phone' => $phone,
        'platform.super_admin.password' => $password,
        'platform.super_admin.name' => $name,
    ]);

    test()->seed(SuperAdminSeeder::class);
}

it('creates the super admin from config', function () {
    seedSuperAdmin('01005556667', 'strong-pass-1', 'Ops');

    $user = User::query()->where('phone', '+201005556667')->sole();

    expect($user->isSuperAdmin())->toBeTrue()
        ->and($user->name)->toBe('Ops')
        ->and($user->phone_verified_at)->not->toBeNull()
        ->and(Hash::check('strong-pass-1', $user->password))->toBeTrue();
});

it('is safe to run twice and never resets the password', function () {
    seedSuperAdmin('+201005556667', 'strong-pass-1');
    seedSuperAdmin('+201005556667', 'another-pass-2');

    $user = User::query()->where('phone', '+201005556667')->sole();

    expect(Hash::check('strong-pass-1', $user->password))->toBeTrue();
});

it('promotes an existing account with the same phone', function () {
    $user = User::factory()->create(['phone' => '+201005556667']);

    seedSuperAdmin('01005556667', 'strong-pass-1');

    expect($user->fresh()->isSuperAdmin())->toBeTrue()
        ->and(User::query()->count())->toBe(1);
});

it('skips when the phone or password is missing', function (?string $phone, ?string $password) {
    seedSuperAdmin($phone, $password);

    expect(User::query()->count())->toBe(0);
})->with([
    'no phone' => [null, 'strong-pass-1'],
    'no password' => ['01005556667', null],
    'both empty' => ['', ''],
]);

it('skips an invalid phone or a weak password', function (string $phone, string $password) {
    seedSuperAdmin($phone, $password);

    expect(User::query()->count())->toBe(0);
})->with([
    'invalid phone' => ['12345', 'strong-pass-1'],
    'short password' => ['01005556667', 'short'],
]);
