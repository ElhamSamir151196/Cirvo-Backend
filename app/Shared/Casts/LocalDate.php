<?php

namespace App\Shared\Casts;

use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;

/**
 * A calendar date without time or timezone (e.g. "2026-12-19" in the organization's local time).
 * Always stored as "Y-m-d" so string comparisons in queries behave the same on PostgreSQL and SQLite
 * (Laravel's `date` cast stores "Y-m-d 00:00:00" on SQLite).
 *
 * @implements CastsAttributes<CarbonImmutable, string|DateTimeInterface>
 */
final class LocalDate implements CastsAttributes
{
    public function get(Model $model, string $key, mixed $value, array $attributes): ?CarbonImmutable
    {
        return $value === null ? null : CarbonImmutable::createFromFormat('Y-m-d', substr((string) $value, 0, 10))->startOfDay();
    }

    public function set(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        if ($value === null) {
            return null;
        }

        return $value instanceof DateTimeInterface ? $value->format('Y-m-d') : substr((string) $value, 0, 10);
    }
}
