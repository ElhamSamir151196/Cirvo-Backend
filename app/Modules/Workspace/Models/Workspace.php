<?php

namespace App\Modules\Workspace\Models;

use App\Shared\Traits\BelongsToOrganization;
use App\Shared\Traits\HasSlug;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A 2D office of an organization (tenant-scoped). URLs use the slug, unique per organization.
 *
 * @property string $id
 * @property string $organization_id
 * @property string $name
 * @property string $slug
 * @property ?string $description
 * @property ?array<string, mixed> $map_config
 * @property bool $is_default
 */
#[Fillable(['name', 'slug', 'description', 'map_config', 'is_default'])]
class Workspace extends Model
{
    use BelongsToOrganization, HasSlug, HasUuids;

    /** @var array<string, mixed> */
    protected $attributes = ['is_default' => false];

    protected function slugScope(): array
    {
        return ['organization_id'];
    }

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return ['map_config' => 'array', 'is_default' => 'boolean'];
    }

    /** @return HasMany<Room, $this> */
    public function rooms(): HasMany
    {
        return $this->hasMany(Room::class)->orderBy('sort_order')->orderBy('name');
    }

    /** Map size in tiles, or null while no map is uploaded. */
    public function mapSize(): ?array
    {
        $map = $this->map_config;

        return isset($map['width'], $map['height']) ? ['width' => (int) $map['width'], 'height' => (int) $map['height']] : null;
    }
}
