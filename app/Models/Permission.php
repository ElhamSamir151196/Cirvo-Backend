<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Spatie\Permission\Models\Permission as SpatiePermission;

/**
 * Spatie permission with a UUID primary key.
 */
class Permission extends SpatiePermission
{
    use HasUuids;
}
