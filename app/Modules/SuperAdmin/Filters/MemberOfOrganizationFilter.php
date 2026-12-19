<?php

namespace App\Modules\SuperAdmin\Filters;

use App\Shared\Filters\Contracts\Filter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

/** `filter[organization]={id or slug}`: users with a membership (any status) in that company. */
final class MemberOfOrganizationFilter implements Filter
{
    public function apply(Builder $query, mixed $value): void
    {
        $value = (string) $value;

        $query->whereHas('memberships.organization', fn (Builder $q) => Str::isUuid($value)
            ? $q->whereKey($value)
            : $q->where('slug', $value));
    }
}
