<?php

namespace App\Shared\Filters\Contracts;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * One filter = one class (Strategy). A QueryFilters object pipes the query
 * through every filter whose key is present in the request.
 */
interface Filter
{
    /**
     * @param  Builder<Model>  $query
     */
    public function apply(Builder $query, mixed $value): void;
}
