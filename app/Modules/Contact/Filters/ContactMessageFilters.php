<?php

namespace App\Modules\Contact\Filters;

use App\Shared\Filters\Common\DateRangeFilter;
use App\Shared\Filters\Common\EqualsFilter;
use App\Shared\Filters\Common\SearchFilter;
use App\Shared\Filters\QueryFilters;

/**
 * ?filter[status]=new&filter[search]=academy&filter[date_from]=2026-12-01&sort=-created_at
 */
final class ContactMessageFilters extends QueryFilters
{
    protected function filters(): array
    {
        return [
            'status' => new EqualsFilter('status'),
            'search' => new SearchFilter(['name', 'organization', 'email']),
            'date_from' => new DateRangeFilter('created_at', '>='),
            'date_to' => new DateRangeFilter('created_at', '<='),
        ];
    }
}
