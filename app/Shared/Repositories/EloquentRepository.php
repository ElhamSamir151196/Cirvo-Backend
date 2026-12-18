<?php

namespace App\Shared\Repositories;

use App\Shared\Filters\QueryFilters;
use App\Shared\Repositories\Contracts\RepositoryInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Default Eloquent implementation of RepositoryInterface.
 *
 * @template TModel of Model
 *
 * @implements RepositoryInterface<TModel>
 */
abstract class EloquentRepository implements RepositoryInterface
{
    /** @return class-string<TModel> */
    abstract protected function model(): string;

    /** @return Builder<TModel> */
    protected function query(): Builder
    {
        return $this->model()::query();
    }

    public function find(string $id): ?Model
    {
        return $this->query()->find($id);
    }

    public function findOrFail(string $id): Model
    {
        return $this->query()->findOrFail($id);
    }

    public function create(array $attributes): Model
    {
        return $this->query()->create($attributes);
    }

    public function update(Model $model, array $attributes): Model
    {
        $model->fill($attributes)->save();

        return $model->refresh();
    }

    public function delete(Model $model): void
    {
        $model->delete();
    }

    public function paginate(?QueryFilters $filters = null, int $perPage = 15): LengthAwarePaginator
    {
        $query = $this->query();

        if ($filters !== null) {
            $query = $filters->apply($query);
        }

        return $query->paginate(min(max($perPage, 1), 100));
    }
}
