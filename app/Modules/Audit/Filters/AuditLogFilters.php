<?php

namespace App\Modules\Audit\Filters;

use App\Shared\Filters\Common\DateRangeFilter;
use App\Shared\Filters\Common\EqualsFilter;
use App\Shared\Filters\Common\UuidFilter;
use App\Shared\Filters\QueryFilters;

/**
 * ?filter[action]=member.role_changed,member.removed&filter[actor_id]=…&filter[date_from]=2026-12-01
 */
final class AuditLogFilters extends QueryFilters
{
    protected function filters(): array
    {
        return [
            'action' => new EqualsFilter('action'),
            'actor_id' => new UuidFilter('actor_id'),
            'subject_id' => new UuidFilter('subject_id'),
            'date_from' => DateRangeFilter::from('created_at'),
            'date_to' => DateRangeFilter::to('created_at'),
        ];
    }

    protected function sortable(): array
    {
        return ['created_at' => 'created_at'];
    }

    /** The controller orders newest first itself. */
    protected function defaultSort(): ?string
    {
        return null;
    }
}
