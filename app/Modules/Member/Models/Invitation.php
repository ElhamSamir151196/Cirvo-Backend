<?php

namespace App\Modules\Member\Models;

use App\Models\User;
use App\Modules\Member\Enums\InvitationStatus;
use App\Modules\Member\Services\InvitationSender;
use App\Modules\Organization\Enums\OrganizationRole;
use App\Modules\Organization\Models\Organization;
use App\Shared\Traits\BelongsToOrganization;
use App\Shared\Traits\Filterable;
use Illuminate\Contracts\Encryption\DecryptException;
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
 * @property ?string $link_token
 * @property InvitationStatus $status
 * @property Carbon $expires_at
 * @property ?Carbon $last_sent_at
 * @property int $send_count
 * @property-read Organization $organization
 * @property-read ?Team $team
 * @property-read ?User $inviter
 */
#[Fillable(['organization_id', 'phone', 'role', 'team_id', 'token_hash', 'status', 'invited_by', 'expires_at', 'last_sent_at', 'send_count'])]
#[Hidden(['token_hash', 'link_token'])]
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
            'link_token' => 'encrypted',
            'expires_at' => 'datetime',
            'last_sent_at' => 'datetime',
            'accepted_at' => 'datetime',
            'revoked_at' => 'datetime',
            'send_count' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        // A finished invitation has no use for its link.
        self::saving(function (self $invitation): void {
            if ($invitation->status !== InvitationStatus::Pending) {
                $invitation->link_token = null;
            }
        });
    }

    /** The link to share, while it works. Null when it can't be used or was sent before links were kept. */
    public function link(): ?string
    {
        if (! $this->isUsable()) {
            return null;
        }

        try {
            return $this->link_token === null ? null : InvitationSender::link($this->link_token);
        } catch (DecryptException) {
            return null; // APP_KEY changed since it was sent: a resend makes a new link.
        }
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
