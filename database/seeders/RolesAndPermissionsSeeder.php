<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use App\Modules\Organization\Enums\OrganizationRole;
use App\Modules\Organization\Enums\Permission as PermissionEnum;
use Illuminate\Database\Seeder;
use Spatie\Permission\PermissionRegistrar;

/**
 * Syncs the role → permission matrix defined in OrganizationRole::permissions().
 *
 * Roles are global (organization_id = NULL) and assigned per organization, so one seed serves every tenant.
 * Safe to run many times (idempotent): php artisan db:seed --class=RolesAndPermissionsSeeder
 */
class RolesAndPermissionsSeeder extends Seeder
{
    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        setPermissionsTeamId(null);

        foreach (PermissionEnum::cases() as $permission) {
            Permission::findOrCreate($permission->value, 'web');
        }

        foreach (OrganizationRole::cases() as $role) {
            $model = Role::query()->firstOrCreate(
                ['name' => $role->value, 'guard_name' => 'web', 'organization_id' => null],
            );

            $model->syncPermissions(array_map(fn (PermissionEnum $p) => $p->value, $role->permissions()));
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
