<?php

namespace App\Shared\Traits;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

/**
 * Generates a URL slug on create, unique inside the model's scope.
 *
 * - Source column: override slugSource() (default "name").
 * - Scope: override slugScope() to return parent columns, e.g. ['workspace_id'],
 *   so two workspaces can both have a room called "meeting-room".
 * - Arabic names are transliterated; if nothing usable is left, a short random slug is used.
 * - Slugs do NOT change when the name changes (URLs stay stable). Set `slug` explicitly to change it.
 *
 * Routes bind by slug explicitly: Route::get('rooms/{room:slug}', ...).
 */
trait HasSlug
{
    public static function bootHasSlug(): void
    {
        static::creating(function (self $model): void {
            $model->slug = $model->generateUniqueSlug(
                filled($model->slug) ? (string) $model->slug : (string) $model->getAttribute($model->slugSource())
            );
        });

        static::updating(function (self $model): void {
            if ($model->isDirty('slug')) {
                $model->slug = $model->generateUniqueSlug((string) $model->slug);
            }
        });
    }

    protected function slugSource(): string
    {
        return 'name';
    }

    /**
     * Columns that define where the slug must be unique (empty = globally unique in the table).
     *
     * @return array<int, string>
     */
    protected function slugScope(): array
    {
        return [];
    }

    public function generateUniqueSlug(string $value): string
    {
        $base = Str::slug($value, '-', 'ar');

        if ($base === '') {
            $base = Str::lower(Str::random(8));
        }

        $base = Str::limit($base, 80, '');
        $slug = $base;
        $suffix = 2;

        while ($this->slugExists($slug)) {
            $slug = $base.'-'.$suffix++;
        }

        return $slug;
    }

    private function slugExists(string $slug): bool
    {
        /** @var Builder<static> $query */
        $query = static::query()->withoutGlobalScopes()->where('slug', $slug);

        foreach ($this->slugScope() as $column) {
            $query->where($column, $this->getAttribute($column));
        }

        if ($this->exists) {
            $query->whereKeyNot($this->getKey());
        }

        return $query->exists();
    }
}
