<?php

namespace App\Modules\SuperAdmin\Console;

use App\Models\User;
use App\Modules\SuperAdmin\Actions\ProvisionSuperAdminAction;
use App\Shared\Support\PhoneNumber;
use Illuminate\Console\Command;
use InvalidArgumentException;

use function Laravel\Prompts\password;
use function Laravel\Prompts\text;

/**
 * Creates (or promotes) a platform super admin. There is deliberately no API for this.
 * SuperAdminSeeder does the same from .env (ADMIN_PHONE_NUMBER / ADMIN_PASSWORD).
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

    public function handle(ProvisionSuperAdminAction $provision): int
    {
        $phone = (string) ($this->option('phone') ?: text('Phone number', required: true));
        $normalized = PhoneNumber::normalize($phone);

        if ($normalized === null) {
            $this->error('Invalid phone number.');

            return self::FAILURE;
        }

        $exists = User::query()->where('phone', $normalized)->exists();

        // Name and password are only needed for a new account; an existing one is just promoted.
        $name = $exists ? '' : (string) ($this->option('name') ?: text('Name', required: true));
        $plain = $exists ? null : (string) ($this->option('password') ?: password('Password (min 8 characters)', required: true));

        try {
            $result = $provision->execute($normalized, $name, $plain);
        } catch (InvalidArgumentException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->info($result['created']
            ? "Super admin {$normalized} created."
            : "Existing account {$normalized} is now a super admin.");

        return self::SUCCESS;
    }
}
