<?php

namespace App\Shared\Filters;

use App\Shared\Filters\Contracts\Filter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Pipeline\Pipeline;
use Illuminate\Support\Str;

/**
 * Base class for a resource's allowed filters & sorts (Pipeline pattern).
 *
 * Query string convention (same for web and mobile):
 *   ?filter[status]=late&filter[search]=ali&filter[date_from]=2026-12-01&sort=-created_at
 *
 * Only keys declared in filters() / sortable() are applied — anything else is ignored,
 * so clients can never filter or sort on arbitrary columns.
 */
abstract class QueryFilters
{
    /**
     * @param  array<string, mixed>  $input
     */
    final public function __construct(
        protected array $input = [],
        protected ?string $sort = null,
    ) {}

    public static function fromRequest(Request $request): static
    {
        $input = $request->query('filter', []);

        return new static(
            is_array($input) ? $input : [],
            is_string($request->query('sort')) ? $request->query('sort') : null,
        );
    }

    /**
     * Map of request key => Filter instance.
     *
     * @return array<string, Filter>
     */
    abstract protected function filters(): array;

    /**
     * Map of public sort key => database column.
     *
     * @return array<string, string>
     */
    protected function sortable(): array
    {
        return ['created_at' => 'created_at'];
    }

    protected function defaultSort(): ?string
    {
        return '-created_at';
    }

    /**
     * @template TModel of \Illuminate\Database\Eloquent\Model
     *
     * @param  Builder<TModel>  $query
     * @return Builder<TModel>
     */
    public function apply(Builder $query): Builder
    {
        $stages = [];

        foreach ($this->filters() as $key => $filter) {
            if (! array_key_exists($key, $this->input) || $this->isEmpty($this->input[$key])) {
                continue;
            }

            $value = $this->input[$key];
            $stages[] = function (Builder $query, \Closure $next) use ($filter, $value) {
                $filter->apply($query, $value);

                return $next($query);
            };
        }

        /** @var Builder<TModel> $query */
        $query = app(Pipeline::class)->send($query)->through($stages)->thenReturn();

        return $this->applySort($query);
    }

    /**
     * @template TModel of \Illuminate\Database\Eloquent\Model
     *
     * @param  Builder<TModel>  $query
     * @return Builder<TModel>
     */
    protected function applySort(Builder $query): Builder
    {
        $sort = $this->sort ?? $this->defaultSort();

        if ($sort === null) {
            return $query;
        }

        foreach (explode(',', $sort) as $field) {
            $direction = Str::startsWith($field, '-') ? 'desc' : 'asc';
            $key = ltrim($field, '-');
            $column = $this->sortable()[$key] ?? null;

            if ($column !== null) {
                $query->orderBy($column, $direction);
            }
        }

        return $query;
    }

    private function isEmpty(mixed $value): bool
    {
        return $value === null || $value === '' || $value === [];
    }
}
