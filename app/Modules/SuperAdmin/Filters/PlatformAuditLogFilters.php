<?php

namespace App\Modules\SuperAdmin\Filters;

use App\Shared\Filters\Common\DateRangeFilter;
use App\Shared\Filters\Common\EqualsFilter;
use App\Shared\Filters\Common\UuidFilter;
use App\Shared\Filters\QueryFilters;

/**
 * ?filter[action]=organization.suspended,user.suspended&filter[organization_id]=…&filter[target_user_id]=…
 */
final class PlatformAuditLogFilters extends QueryFilters
{
    protected function filters(): array
    {
        return [
            'action' => new EqualsFilter('action'),
            'actor_id' => new UuidFilter('actor_id'),
            'organization_id' => new UuidFilter('organization_id'),
            'target_user_id' => new UuidFilter('target_user_id'),
            'date_from' => DateRangeFilter::from('created_at'),
            'date_to' => DateRangeFilter::to('created_at'),
        ];
    }

    /** The controller orders newest first itself. */
    protected function defaultSort(): ?string
    {
        return null;
    }
}
