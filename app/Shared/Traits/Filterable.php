<?php

namespace App\Shared\Traits;

use App\Shared\Filters\QueryFilters;
use Illuminate\Database\Eloquent\Builder;

/**
 * Adds `Model::query()->filter($filters)` to any model.
 *
 * Usage: Member::query()->filter(MemberFilters::fromRequest($request))->paginate();
 */
trait Filterable
{
    /**
     * @param  Builder<static>  $query
     * @return Builder<static>
     */
    public function scopeFilter(Builder $query, QueryFilters $filters): Builder
    {
        return $filters->apply($query);
    }
}
