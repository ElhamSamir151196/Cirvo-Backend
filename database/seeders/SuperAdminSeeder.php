<?php

namespace Database\Seeders;

use App\Modules\SuperAdmin\Actions\ProvisionSuperAdminAction;
use Illuminate\Database\Seeder;
use InvalidArgumentException;

/**
 * Creates the platform super admin from ADMIN_PHONE_NUMBER / ADMIN_PASSWORD (config/platform.php).
 *
 * Skips quietly when either value is empty. Safe to run many times:
 * php artisan db:seed --class=SuperAdminSeeder
 */
class SuperAdminSeeder extends Seeder
{
    public function run(ProvisionSuperAdminAction $provision): void
    {
        $phone = (string) config('platform.super_admin.phone');
        $password = (string) config('platform.super_admin.password');

        if ($phone === '' || $password === '') {
            $this->command?->warn('Super admin skipped: set ADMIN_PHONE_NUMBER and ADMIN_PASSWORD in .env.');

            return;
        }

        try {
            $result = $provision->execute($phone, (string) config('platform.super_admin.name'), $password);
        } catch (InvalidArgumentException $e) {
            $this->command?->error('Super admin skipped: '.$e->getMessage());

            return;
        }

        $this->command?->info($result['created'] ? 'Super admin created.' : 'Super admin already exists (password unchanged).');
    }
}
