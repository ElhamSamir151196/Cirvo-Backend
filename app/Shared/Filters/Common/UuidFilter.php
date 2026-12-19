<?php

namespace App\Shared\Filters\Common;

use App\Shared\Filters\Contracts\Filter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

/**
 * `filter[actor_id]={uuid}` (or a comma list). A value that is not a UUID matches nothing
 * instead of reaching PostgreSQL, which would reject it with a 500.
 */
final class UuidFilter implements Filter
{
    public function __construct(private readonly string $column) {}

    public function apply(Builder $query, mixed $value): void
    {
        $values = array_values(array_filter(
            is_array($value) ? $value : explode(',', (string) $value),
            fn ($id) => is_string($id) && Str::isUuid($id),
        ));

        $values === []
            ? $query->whereRaw('1 = 0')
            : $query->whereIn($this->column, $values);
    }
}
