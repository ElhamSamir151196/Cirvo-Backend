<?php

namespace App\Modules\SuperAdmin\Filters;

use App\Shared\Filters\Common\BooleanFilter;
use App\Shared\Filters\Common\DateRangeFilter;
use App\Shared\Filters\Common\EqualsFilter;
use App\Shared\Filters\Common\SearchFilter;
use App\Shared\Filters\QueryFilters;

/**
 * ?filter[search]=layla&filter[status]=suspended&filter[organization]=bright-academy&filter[super_admin]=1&sort=-last_login_at
 */
final class PlatformUserFilters extends QueryFilters
{
    protected function filters(): array
    {
        return [
            'search' => new SearchFilter(['name', 'phone']),
            'status' => new EqualsFilter('status'),
            'organization' => new MemberOfOrganizationFilter,
            'super_admin' => new BooleanFilter('is_super_admin'),
            'date_from' => DateRangeFilter::from('created_at'),
            'date_to' => DateRangeFilter::to('created_at'),
        ];
    }

    protected function sortable(): array
    {
        return ['created_at' => 'created_at', 'name' => 'name', 'last_login_at' => 'last_login_at'];
    }
}
