<?php

namespace App\Modules\Member\Filters\Rules;

use App\Models\User;
use App\Shared\Filters\Contracts\Filter;
use Illuminate\Database\Eloquent\Builder;

/**
 * `filter[role]=mentor` or `mentor,student` — the member's role inside the membership's organization.
 * Roles live in Spatie's model_has_roles table with the organization id as the team column.
 */
final class MemberRoleFilter implements Filter
{
    public function apply(Builder $query, mixed $value): void
    {
        $roles = is_array($value) ? $value : explode(',', (string) $value);

        $query->whereExists(function ($sub) use ($roles) {
            $sub->selectRaw('1')
                ->from(config('permission.table_names.model_has_roles').' as mhr')
                ->join(config('permission.table_names.roles').' as r', 'r.id', '=', 'mhr.'.(config('permission.column_names.role_pivot_key') ?? 'role_id'))
                ->whereColumn('mhr.'.config('permission.column_names.model_morph_key'), 'organization_members.user_id')
                ->whereColumn('mhr.'.config('permission.column_names.team_foreign_key'), 'organization_members.organization_id')
                ->where('mhr.model_type', (new User)->getMorphClass())
                ->whereIn('r.name', $roles);
        });
    }
}
