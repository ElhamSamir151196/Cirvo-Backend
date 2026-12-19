<?php

namespace App\Modules\SuperAdmin\Actions;

use App\Models\User;
use App\Shared\Enums\UserStatus;
use App\Shared\Support\PhoneNumber;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;
use InvalidArgumentException;

/**
 * Creates a platform super admin, or promotes the account that already owns the phone.
 * Used by the cirvo:super-admin command and by SuperAdminSeeder.
 *
 * An existing account keeps its password: running the seeder again never resets it.
 */
final class ProvisionSuperAdminAction
{
    /**
     * @return array{user: User, created: bool}
     *
     * @throws InvalidArgumentException when the phone or the password is not valid
     */
    public function execute(string $phone, string $name, ?string $password): array
    {
        $normalized = PhoneNumber::normalize($phone);

        if ($normalized === null) {
            throw new InvalidArgumentException('Invalid phone number.');
        }

        $user = User::query()->where('phone', $normalized)->first();

        if ($user !== null) {
            $user->forceFill(['is_super_admin' => true])->save();

            return ['user' => $user, 'created' => false];
        }

        $validator = Validator::make(['password' => $password], ['password' => ['required', 'string', Password::defaults()]]);

        if ($validator->fails()) {
            throw new InvalidArgumentException($validator->errors()->first('password'));
        }

        $user = User::query()->create([
            'name' => $name,
            'phone' => $normalized,
            'password' => $password,
            'status' => UserStatus::Active,
        ]);
        $user->forceFill(['is_super_admin' => true, 'phone_verified_at' => now()])->save();

        return ['user' => $user, 'created' => true];
    }
}
