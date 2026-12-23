<?php

namespace App\Modules\Workspace\Services;

use App\Models\User;
use App\Modules\Organization\Enums\Permission;
use App\Modules\Workspace\Models\Room;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The single rule for "may this person enter this room?" (SRS FR-VO-03). The API uses it for
 * `can_enter`; the world server (Phase 8) receives the same answer inside its signed token,
 * so the rule is enforced on the server, never only by hiding UI.
 *
 *  - room managers (admins) may enter every room;
 *  - public rooms: every active member of the organization;
 *  - private rooms: people on the room's member list, and those an admin let in for this visit.
 * Must be called inside the organization context (the user's permissions are per organization).
 */
final class RoomAccess
{
    public function canEnter(User $user, Room $room): bool
    {
        return $this->enterableIds($user, collect([$room]))->contains($room->id);
    }

    /**
     * Ids of the given rooms the user may enter (one query for all private rooms).
     *
     * @param  Collection<int, Room>  $rooms
     * @return Collection<int, string>
     */
    public function enterableIds(User $user, Collection $rooms): Collection
    {
        if ($user->hasPermissionTo(Permission::RoomsManage->value)) {
            return $rooms->pluck('id');
        }

        $private = $rooms->where('is_private', true)->pluck('id');
        $listed = $private->isEmpty() ? collect() : DB::table('room_members')->select('room_id')
            ->where('user_id', $user->id)
            ->whereIn('room_id', $private)
            ->union(DB::table('room_entry_requests')->select('room_id')
                ->where('user_id', $user->id)
                ->whereIn('room_id', $private)
                ->where('granted_until', '>', now()))
            ->pluck('room_id');

        return $rooms->filter(fn (Room $room) => ! $room->is_private || $listed->contains($room->id))->pluck('id')->values();
    }
}
