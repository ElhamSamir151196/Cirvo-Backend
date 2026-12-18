<?php

namespace App\Modules\Member\Support;

use App\Models\User;
use App\Modules\Organization\Enums\OrganizationRole;
use App\Modules\Organization\Support\PermissionTeam;
use Illuminate\Support\Facades\DB;

/**
 * Reads and writes organization roles without N+1 queries.
 * Spatie stores roles per organization in model_has_roles (team column = organization_id).
 */
final class MemberRoles
{
    /**
     * Role name per user id, for many users of one organization, in a single query.
     *
     * @param  array<int, string>  $userIds
     * @return array<string, string>
     */
    public function forUsers(string $organizationId, array $userIds): array
    {
        if ($userIds === []) {
            return [];
        }

        $userKey = 'mhr.'.config('permission.column_names.model_morph_key');

        return DB::table(config('permission.table_names.model_has_roles').' as mhr')
            ->join(config('permission.table_names.roles').' as r', 'r.id', '=', 'mhr.'.(config('permission.column_names.role_pivot_key') ?? 'role_id'))
            ->where('mhr.'.config('permission.column_names.team_foreign_key'), $organizationId)
            ->where('mhr.model_type', (new User)->getMorphClass())
            ->whereIn($userKey, $userIds)
            ->pluck('r.name', $userKey)
            ->all();
    }

    /**
     * Ids of the users who have one role in one organization.
     *
     * @return array<int, string>
     */
    public function userIdsWithRole(string $organizationId, OrganizationRole $role): array
    {
        $userKey = 'mhr.'.config('permission.column_names.model_morph_key');

        return DB::table(config('permission.table_names.model_has_roles').' as mhr')
            ->join(config('permission.table_names.roles').' as r', 'r.id', '=', 'mhr.'.(config('permission.column_names.role_pivot_key') ?? 'role_id'))
            ->where('mhr.'.config('permission.column_names.team_foreign_key'), $organizationId)
            ->where('mhr.model_type', (new User)->getMorphClass())
            ->where('r.name', $role->value)
            ->pluck($userKey)
            ->all();
    }

    public function of(User $user, string $organizationId): ?OrganizationRole
    {
        $role = $this->forUsers($organizationId, [$user->id])[$user->id] ?? null;

        return $role === null ? null : OrganizationRole::tryFrom($role);
    }

    /** Replaces the user's role inside one organization (roles in other organizations are untouched). */
    public function set(User $user, string $organizationId, OrganizationRole $role): void
    {
        PermissionTeam::run($organizationId, fn () => $user->syncRoles([$role->value]), $user);
    }

    public function remove(User $user, string $organizationId): void
    {
        PermissionTeam::run($organizationId, fn () => $user->syncRoles([]), $user);
    }

    /**
     * Members per role in one organization (only users who still have a membership there).
     *
     * @return array<string, int>
     */
    public function countByRole(string $organizationId): array
    {
        $userKey = 'mhr.'.config('permission.column_names.model_morph_key');

        return DB::table(config('permission.table_names.model_has_roles').' as mhr')
            ->join(config('permission.table_names.roles').' as r', 'r.id', '=', 'mhr.'.(config('permission.column_names.role_pivot_key') ?? 'role_id'))
            ->join('organization_members as om', function ($join) use ($userKey, $organizationId) {
                $join->on('om.user_id', '=', $userKey)->where('om.organization_id', '=', $organizationId);
            })
            ->where('mhr.'.config('permission.column_names.team_foreign_key'), $organizationId)
            ->where('mhr.model_type', (new User)->getMorphClass())
            ->groupBy('r.name')
            ->selectRaw('r.name as role, COUNT(*) as total')
            ->pluck('total', 'role')
            ->map(fn ($total) => (int) $total)
            ->all();
    }
}
