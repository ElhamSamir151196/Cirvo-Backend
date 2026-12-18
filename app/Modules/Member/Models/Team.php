<?php

namespace App\Modules\Member\Models;

use App\Modules\Organization\Models\OrganizationMember;
use App\Shared\Traits\BelongsToOrganization;
use App\Shared\Traits\HasSlug;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A group inside an organization (e.g. "Frontend"). Tenant-scoped.
 *
 * @property string $id
 * @property string $organization_id
 * @property string $name
 * @property string $slug
 */
#[Fillable(['name', 'slug'])]
class Team extends Model
{
    use BelongsToOrganization, HasSlug, HasUuids;

    /** Slugs are unique per organization, not globally. */
    protected function slugScope(): array
    {
        return ['organization_id'];
    }

    /** @return HasMany<OrganizationMember, $this> */
    public function memberships(): HasMany
    {
        return $this->hasMany(OrganizationMember::class);
    }
}
