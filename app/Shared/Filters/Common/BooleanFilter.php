<?php

namespace App\Shared\Filters\Common;

use App\Shared\Filters\Contracts\Filter;
use Illuminate\Database\Eloquent\Builder;

/** `filter[super_admin]=1` / `true` / `0` / `false`. Anything else is ignored. */
final class BooleanFilter implements Filter
{
    public function __construct(private readonly string $column) {}

    public function apply(Builder $query, mixed $value): void
    {
        $flag = filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);

        if ($flag !== null) {
            $query->where($this->column, $flag);
        }
    }
}
