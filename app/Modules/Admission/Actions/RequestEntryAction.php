<?php

namespace App\Modules\Admission\Actions;

use App\Models\User;
use App\Modules\Admission\Enums\EntryStatus;
use App\Modules\Admission\Exceptions\EntryNotNeeded;
use App\Modules\Admission\Models\RoomEntryRequest;
use App\Modules\Workspace\Models\Room;
use App\Modules\Workspace\Services\RoomAccess;
use Illuminate\Support\Facades\DB;

/** Asks to enter a private room. Asking again while waiting continues the same request. */
final class RequestEntryAction
{
    public function __construct(private readonly RoomAccess $access) {}

    public function execute(Room $room, User $user): RoomEntryRequest
    {
        if ($this->access->canEnter($user, $room)) {
            throw new EntryNotNeeded;
        }

        return DB::transaction(function () use ($room, $user): RoomEntryRequest {
            // One at a time per person, so a double click doesn't make two requests.
            User::query()->whereKey($user->id)->lockForUpdate()->first();

            $request = RoomEntryRequest::query()->firstOrNew(['room_id' => $room->id, 'user_id' => $user->id, 'status' => EntryStatus::Pending]);
            $request->fill(['last_seen_at' => now()])->save();

            return $request;
        });
    }
}
