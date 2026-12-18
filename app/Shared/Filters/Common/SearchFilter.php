<?php

namespace App\Shared\Filters\Common;

use App\Shared\Filters\Contracts\Filter;
use Illuminate\Database\Eloquent\Builder;

/** `filter[search]=ali` → case-insensitive match on any of the given columns. */
final class SearchFilter implements Filter
{
    /**
     * @param  array<int, string>  $columns
     */
    public function __construct(private readonly array $columns) {}

    public function apply(Builder $query, mixed $value): void
    {
        $term = '%'.mb_strtolower(trim((string) $value)).'%';

        $query->where(function (Builder $query) use ($term) {
            foreach ($this->columns as $column) {
                $query->orWhereRaw('LOWER('.$query->getQuery()->getGrammar()->wrap($column).') LIKE ?', [$term]);
            }
        });
    }
}
