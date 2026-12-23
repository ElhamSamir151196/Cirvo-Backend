<?php

namespace App\Modules\AccessLink\Models;

use App\Modules\AccessLink\Enums\GuestStatus;
use App\Shared\Traits\BelongsToOrganization;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A guest who entered through a public guest link. It is NOT a user account: it has a display
 * name, the link's limited permissions and a secret session token (hash stored), and can never
 * act as a member (SRS §4.4). The world server (Phase 8) accepts it only for the link's room.
 *
 * @property string $id
 * @property string $organization_id
 * @property string $access_link_id
 * @property string $display_name
 * @property GuestStatus $status
 * @property Carbon $expires_at
 * @property ?Carbon $decided_at
 * @property ?Carbon $present_until
 * @property ?Carbon $last_seen_at
 * @property-read AccessLink $accessLink
 */
#[Fillable(['organization_id', 'access_link_id', 'display_name', 'status', 'expires_at', 'ip_address'])]
class GuestSession extends Model
{
    use BelongsToOrganization, HasUuids;

    /** A guest visit lasts at most this long (or until the link expires). */
    public const MAX_HOURS = 8;

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return [
            'status' => GuestStatus::class,
            'expires_at' => 'datetime',
            'decided_at' => 'datetime',
            'present_until' => 'datetime',
            'last_seen_at' => 'datetime',
        ];
    }

    /** In the room right now, as last heard from the world server. */
    public function isInside(): bool
    {
        return $this->status === GuestStatus::Approved && ($this->present_until?->isFuture() ?? false);
    }

    public static function findByToken(string $token): ?self
    {
        return self::query()->withoutGlobalScopes()
            ->where('token_hash', AccessLink::hashToken($token))
            ->first();
    }

    /** @return BelongsTo<AccessLink, $this> */
    public function accessLink(): BelongsTo
    {
        return $this->belongsTo(AccessLink::class);
    }
}
