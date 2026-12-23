<?php

namespace App\Modules\Admission\Models;

use App\Models\User;
use App\Modules\Admission\Enums\EntryStatus;
use App\Modules\Workspace\Models\Room;
use App\Shared\Traits\BelongsToOrganization;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A member asking to enter a private room. Approval lets them in for this visit: `granted_until` moves
 * ahead while they stay in the office (RoomAccess reads it), and runs out soon after they leave.
 *
 * @property string $id
 * @property string $organization_id
 * @property string $room_id
 * @property string $user_id
 * @property EntryStatus $status
 * @property Carbon $last_seen_at
 * @property ?Carbon $granted_until
 * @property ?Carbon $created_at
 * @property-read Room $room
 * @property-read User $user
 */
#[Fillable(['room_id', 'user_id', 'status', 'last_seen_at'])]
class RoomEntryRequest extends Model
{
    use BelongsToOrganization, HasUuids;

    /** How long an approval outlives the last sign that the member is in the office (longest heartbeat: 5 minutes). */
    public const GRANT_MINUTES = 15;

    /** Someone who stopped checking for an answer this long ago has given up. Background tabs check once a minute. */
    public const WAITING_MINUTES = 2;

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return [
            'status' => EntryStatus::class,
            'last_seen_at' => 'datetime',
            'granted_until' => 'datetime',
            'decided_at' => 'datetime',
        ];
    }

    /** @param  Builder<RoomEntryRequest>  $query */
    public function scopeWaiting(Builder $query): void
    {
        $query->where('status', EntryStatus::Pending)->where('last_seen_at', '>', now()->subMinutes(self::WAITING_MINUTES));
    }

    /** @return BelongsTo<Room, $this> */
    public function room(): BelongsTo
    {
        return $this->belongsTo(Room::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
