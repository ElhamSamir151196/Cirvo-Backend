<?php

namespace App\Modules\Organization\Support;

use App\Models\User;
use Closure;

/**
 * Runs code with Spatie's permission "team" set to an organization, then restores the previous one.
 *
 * Roles/permissions are per organization (teams mode), so reading or assigning a role for a
 * specific organization must happen inside run(). Cached role relations on the user are reset
 * so values from another organization never leak in.
 */
final class PermissionTeam
{
    /**
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    public static function run(string $organizationId, Closure $callback, ?User $user = null): mixed
    {
        $previous = getPermissionsTeamId();
        setPermissionsTeamId($organizationId);
        $user?->unsetRelation('roles')->unsetRelation('permissions');

        try {
            return $callback();
        } finally {
            setPermissionsTeamId($previous);
            $user?->unsetRelation('roles')->unsetRelation('permissions');
        }
    }
}
