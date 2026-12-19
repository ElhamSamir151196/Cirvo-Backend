<?php

namespace App\Modules\Organization\Models;

use App\Models\User;
use App\Modules\Organization\Enums\ExpectedStudents;
use App\Modules\Organization\Enums\OrganizationStatus;
use App\Shared\Traits\Filterable;
use App\Shared\Traits\HasSlug;
use Database\Factories\OrganizationFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * The tenant. Not tenant-scoped itself (it IS the tenant); access is checked by membership.
 *
 * @property string $id
 * @property string $name
 * @property string $slug
 * @property OrganizationStatus $status
 */
#[Fillable(['name', 'slug', 'status', 'expected_students', 'timezone', 'locale', 'settings', 'owner_id', 'terms_accepted_at'])]
#[UseFactory(OrganizationFactory::class)]
class Organization extends Model
{
    /** @use HasFactory<OrganizationFactory> */
    use Filterable, HasFactory, HasSlug, HasUuids, SoftDeletes;

    /**
     * Same defaults as the migration, so a freshly created model has them without a reload.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'status' => 'pending',
        'timezone' => 'Africa/Cairo',
        'locale' => 'en',
    ];

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return [
            'status' => OrganizationStatus::class,
            'expected_students' => ExpectedStudents::class,
            'settings' => 'array',
            'terms_accepted_at' => 'datetime',
            'approved_at' => 'datetime',
            'rejected_at' => 'datetime',
            'suspended_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    /** @return HasMany<OrganizationMember, $this> */
    public function memberships(): HasMany
    {
        return $this->hasMany(OrganizationMember::class);
    }

    /** @return BelongsToMany<User, $this> */
    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'organization_members')
            ->using(OrganizationMember::class)
            ->withPivot(['id', 'team_id', 'status', 'joined_at'])
            ->withTimestamps();
    }

    public function isActive(): bool
    {
        return $this->status === OrganizationStatus::Active;
    }
}
