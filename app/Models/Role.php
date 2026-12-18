<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Spatie\Permission\Models\Role as SpatieRole;

/**
 * Spatie role with a UUID primary key.
 * Roles are scoped per organization (teams mode, column `organization_id`).
 */
class Role extends SpatieRole
{
    use HasUuids;
}
