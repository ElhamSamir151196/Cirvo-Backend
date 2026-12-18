<?php

namespace App\Shared\Filters\Common;

use App\Shared\Filters\Contracts\Filter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

/** `filter[date_from]=2026-12-01` (operator >=) or `filter[date_to]=2026-12-31` (operator <=). */
final class DateRangeFilter implements Filter
{
    public function __construct(
        private readonly string $column,
        private readonly string $operator,
    ) {}

    public static function from(string $column): self
    {
        return new self($column, '>=');
    }

    public static function to(string $column): self
    {
        return new self($column, '<=');
    }

    public function apply(Builder $query, mixed $value): void
    {
        $date = Carbon::parse((string) $value);
        $date = $this->operator === '>=' ? $date->startOfDay() : $date->endOfDay();

        $query->where($this->column, $this->operator, $date);
    }
}
