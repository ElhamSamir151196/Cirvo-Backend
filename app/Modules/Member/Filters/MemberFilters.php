<?php

namespace App\Modules\Member\Filters;

use App\Modules\Member\Filters\Rules\MemberRoleFilter;
use App\Modules\Member\Filters\Rules\MemberTeamFilter;
use App\Shared\Filters\Common\EqualsFilter;
use App\Shared\Filters\Common\SearchFilter;
use App\Shared\Filters\QueryFilters;

/**
 * ?filter[role]=mentor,student&filter[team]=frontend&filter[status]=active&filter[search]=ali&sort=name
 * The query must join `users` (MemberQuery does), so name/phone can be searched and sorted.
 */
final class MemberFilters extends QueryFilters
{
    protected function filters(): array
    {
        return [
            'role' => new MemberRoleFilter,
            'team' => new MemberTeamFilter,
            'status' => new EqualsFilter('organization_members.status'),
            'search' => new SearchFilter(['users.name', 'users.phone']),
        ];
    }

    protected function sortable(): array
    {
        return [
            'name' => 'users.name',
            'joined_at' => 'organization_members.joined_at',
            'last_login_at' => 'users.last_login_at',
        ];
    }

    protected function defaultSort(): ?string
    {
        return 'name';
    }
}
