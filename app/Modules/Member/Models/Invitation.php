<?php

namespace App\Modules\Member\Models;

use App\Models\User;
use App\Modules\Member\Enums\InvitationStatus;
use App\Modules\Organization\Enums\OrganizationRole;
use App\Modules\Organization\Models\Organization;
use App\Shared\Traits\BelongsToOrganization;
use App\Shared\Traits\Filterable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * SMS invitation to join an organization. Tenant-scoped.
 *
 * @property string $id
 * @property string $organization_id
 * @property string $phone
 * @property OrganizationRole $role
 * @property ?string $team_id
 * @property InvitationStatus $status
 * @property Carbon $expires_at
 * @property ?Carbon $last_sent_at
 * @property int $send_count
 * @property-read Organization $organization
 * @property-read ?Team $team
 * @property-read ?User $inviter
 */
#[Fillable(['organization_id', 'phone', 'role', 'team_id', 'token_hash', 'status', 'invited_by', 'expires_at', 'last_sent_at', 'send_count'])]
#[Hidden(['token_hash'])]
class Invitation extends Model
{
    use BelongsToOrganization, Filterable, HasUuids;

    public const VALID_DAYS = 7;

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return [
            'role' => OrganizationRole::class,
            'status' => InvitationStatus::class,
            'expires_at' => 'datetime',
            'last_sent_at' => 'datetime',
            'accepted_at' => 'datetime',
            'revoked_at' => 'datetime',
            'send_count' => 'integer',
        ];
    }

    public static function hashToken(string $token): string
    {
        return hash('sha256', $token);
    }

    public function isUsable(): bool
    {
        return $this->status === InvitationStatus::Pending && $this->expires_at->isFuture();
    }

    /** @return BelongsTo<Organization, $this> */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    /** @return BelongsTo<Team, $this> */
    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }

    /** @return BelongsTo<User, $this> */
    public function inviter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'invited_by');
    }
}
