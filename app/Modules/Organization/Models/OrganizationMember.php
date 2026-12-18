<?php

namespace App\Modules\Organization\Models;

use App\Models\User;
use App\Modules\Member\Models\Team;
use App\Modules\Organization\Enums\MemberStatus;
use App\Shared\Traits\Filterable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\Pivot;

/**
 * Membership of a user in an organization.
 *
 * @property string $id
 * @property string $organization_id
 * @property string $user_id
 * @property ?string $team_id
 * @property MemberStatus $status
 * @property-read Organization $organization
 * @property-read User $user
 * @property-read ?Team $team
 */
#[Fillable(['organization_id', 'user_id', 'team_id', 'status', 'joined_at'])]
class OrganizationMember extends Pivot
{
    use Filterable, HasUuids;

    protected $table = 'organization_members';

    public $incrementing = false;

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return [
            'status' => MemberStatus::class,
            'joined_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Organization, $this> */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<Team, $this> */
    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }

    public function isActive(): bool
    {
        return $this->status === MemberStatus::Active;
    }
}
