<?php

namespace App\Modules\Organization\Filters;

use App\Shared\Filters\Common\DateRangeFilter;
use App\Shared\Filters\Common\EqualsFilter;
use App\Shared\Filters\Common\SearchFilter;
use App\Shared\Filters\QueryFilters;

/**
 * ?filter[status]=pending&filter[search]=academy&filter[date_from]=2026-12-01&sort=-created_at
 */
final class OrganizationFilters extends QueryFilters
{
    protected function filters(): array
    {
        return [
            'status' => new EqualsFilter('status'),
            'search' => new SearchFilter(['name', 'slug']),
            'date_from' => new DateRangeFilter('created_at', '>='),
            'date_to' => new DateRangeFilter('created_at', '<='),
        ];
    }

    protected function sortable(): array
    {
        return ['created_at' => 'created_at', 'name' => 'name'];
    }
}
