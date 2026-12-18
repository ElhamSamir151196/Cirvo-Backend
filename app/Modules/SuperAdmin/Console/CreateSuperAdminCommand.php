<?php

namespace App\Modules\SuperAdmin\Console;

use App\Models\User;
use App\Shared\Enums\UserStatus;
use App\Shared\Support\PhoneNumber;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

use function Laravel\Prompts\password;
use function Laravel\Prompts\text;

/**
 * Creates (or promotes) a platform super admin. There is deliberately no API for this.
 *
 *   php artisan cirvo:super-admin
 *   php artisan cirvo:super-admin --phone=+201001234567 --name="Ops" --password=secret123
 */
final class CreateSuperAdminCommand extends Command
{
    protected $signature = 'cirvo:super-admin
        {--phone= : Phone number (E.164 or Egyptian national format)}
        {--name= : Display name}
        {--password= : Password (prompted when omitted)}';

    protected $description = 'Create or promote a platform super admin account';

    public function handle(): int
    {
        $phone = PhoneNumber::normalize($this->option('phone') ?: text('Phone number', required: true));

        if ($phone === null) {
            $this->error('Invalid phone number.');

            return self::FAILURE;
        }

        $user = User::query()->where('phone', $phone)->first();

        if ($user !== null) {
            $user->forceFill(['is_super_admin' => true])->save();
            $this->info("Existing account {$phone} is now a super admin.");

            return self::SUCCESS;
        }

        $name = $this->option('name') ?: text('Name', required: true);
        $plain = $this->option('password') ?: password('Password (min 8 characters)', required: true);

        $validator = Validator::make(['password' => $plain], ['password' => ['required', Password::defaults()]]);

        if ($validator->fails()) {
            $this->error($validator->errors()->first('password'));

            return self::FAILURE;
        }

        $user = User::query()->create([
            'name' => $name,
            'phone' => $phone,
            'password' => $plain,
            'status' => UserStatus::Active,
        ]);
        $user->forceFill(['is_super_admin' => true, 'phone_verified_at' => now()])->save();

        $this->info("Super admin {$phone} created.");

        return self::SUCCESS;
    }
}
