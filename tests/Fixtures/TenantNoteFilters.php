<?php

namespace Tests\Fixtures;

use App\Shared\Filters\Common\DateRangeFilter;
use App\Shared\Filters\Common\EqualsFilter;
use App\Shared\Filters\Common\SearchFilter;
use App\Shared\Filters\QueryFilters;

final class TenantNoteFilters extends QueryFilters
{
    protected function filters(): array
    {
        return [
            'status' => new EqualsFilter('status'),
            'search' => new SearchFilter(['name']),
            'date_from' => DateRangeFilter::from('created_at'),
            'date_to' => DateRangeFilter::to('created_at'),
        ];
    }

    protected function sortable(): array
    {
        return ['name' => 'name', 'created_at' => 'created_at'];
    }
}
