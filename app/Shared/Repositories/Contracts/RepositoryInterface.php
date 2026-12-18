<?php

namespace App\Shared\Repositories\Contracts;

use App\Shared\Filters\QueryFilters;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Model;

/**
 * Common data-access contract. Each module extends it with its own interface
 * (e.g. MemberRepositoryInterface) and binds an Eloquent implementation in its ServiceProvider.
 *
 * Actions/Services depend on the interface, never on Eloquent directly → easy to test and to swap
 * (e.g. wrap with a caching Decorator).
 *
 * @template TModel of Model
 */
interface RepositoryInterface
{
    /** @return TModel|null */
    public function find(string $id): ?Model;

    /** @return TModel */
    public function findOrFail(string $id): Model;

    /**
     * @param  array<string, mixed>  $attributes
     * @return TModel
     */
    public function create(array $attributes): Model;

    /**
     * @param  TModel  $model
     * @param  array<string, mixed>  $attributes
     * @return TModel
     */
    public function update(Model $model, array $attributes): Model;

    /** @param  TModel  $model */
    public function delete(Model $model): void;

    /** @return LengthAwarePaginator<int, TModel> */
    public function paginate(?QueryFilters $filters = null, int $perPage = 15): LengthAwarePaginator;
}
