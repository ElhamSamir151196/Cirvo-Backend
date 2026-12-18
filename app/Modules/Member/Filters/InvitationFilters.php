<?php

namespace App\Modules\Member\Filters;

use App\Shared\Filters\Common\EqualsFilter;
use App\Shared\Filters\Common\SearchFilter;
use App\Shared\Filters\QueryFilters;

/** ?filter[status]=pending&filter[role]=student&filter[search]=0100 */
final class InvitationFilters extends QueryFilters
{
    protected function filters(): array
    {
        return [
            'status' => new EqualsFilter('status'),
            'role' => new EqualsFilter('role'),
            'search' => new SearchFilter(['phone']),
        ];
    }

    protected function sortable(): array
    {
        return ['created_at' => 'created_at', 'expires_at' => 'expires_at'];
    }
}
