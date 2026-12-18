<?php

namespace App\Shared\Filters\Common;

use App\Shared\Filters\Contracts\Filter;
use Illuminate\Database\Eloquent\Builder;

/** `filter[status]=late` or `filter[status]=late,absent` (comma list → WHERE IN). */
final class EqualsFilter implements Filter
{
    public function __construct(private readonly string $column) {}

    public function apply(Builder $query, mixed $value): void
    {
        $values = is_array($value) ? $value : explode(',', (string) $value);

        count($values) === 1
            ? $query->where($this->column, $values[0])
            : $query->whereIn($this->column, $values);
    }
}
