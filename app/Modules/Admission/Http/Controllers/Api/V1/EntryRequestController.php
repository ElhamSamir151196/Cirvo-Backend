<?php

namespace App\Modules\Admission\Http\Controllers\Api\V1;

use App\Modules\AccessLink\Enums\GuestStatus;
use App\Modules\AccessLink\Models\GuestSession;
use App\Modules\Admission\Actions\DecideEntryAction;
use App\Modules\Admission\Actions\RequestEntryAction;
use App\Modules\Admission\Enums\EntryStatus;
use App\Modules\Admission\Http\Resources\RoomEntryRequestResource;
use App\Modules\Admission\Models\RoomEntryRequest;
use App\Modules\Organization\Enums\Permission;
use App\Modules\Organization\Http\Concerns\InteractsWithOrganization;
use App\Modules\Workspace\Models\Room;
use App\Modules\Workspace\Models\Workspace;
use App\Shared\Http\Controllers\ApiController;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Asking to enter a private room, and letting people in.
 *
 * @tags Entry requests
 */
final class EntryRequestController extends ApiController
{
    use InteractsWithOrganization;

    /**
     * Ask to enter a private room. `entry_not_needed` (409): you may already enter. Then check the answer
     * every few seconds with `GET /entry-requests/{id}`; a request nobody checks disappears after two minutes.
     */
    public function store(Request $request, Workspace $workspace, Room $room, RequestEntryAction $action): JsonResponse
    {
        return $this->created(new RoomEntryRequestResource($action->execute($room, $this->actor($request))->load('room')), __('api.entry.waiting'));
    }

    /** The answer to your own request: `pending`, `approved` (get a fresh world ticket) or `denied`. */
    public function show(Request $request, RoomEntryRequest $entry): JsonResponse
    {
        $this->ownOnly($request, $entry);
        if ($entry->status === EntryStatus::Pending) {
            $entry->update(['last_seen_at' => now()]);
        }

        return $this->ok(new RoomEntryRequestResource($entry->load('room')));
    }

    /** Stop asking. */
    public function destroy(Request $request, RoomEntryRequest $entry): JsonResponse
    {
        $this->ownOnly($request, $entry);
        RoomEntryRequest::query()->whereKey($entry->id)->where('status', EntryStatus::Pending)->delete();

        return $this->ok(null);
    }

    /**
     * Everyone waiting to be let in right now, first come first: members at private rooms (`kind` = `member`)
     * and guests at guest links (`kind` = `guest`, answered through `/access-links/{link_id}/guests/{id}`).
     * Requires `rooms.manage`; guests also need `access_links.manage`.
     */
    public function index(Request $request): JsonResponse
    {
        $waiting = RoomEntryRequest::query()->waiting()->with(['room', 'user'])->oldest()->limit(50)->get()
            ->map(fn (RoomEntryRequest $entry) => [
                'id' => $entry->id,
                'kind' => 'member',
                'name' => $entry->user->name,
                'room' => $entry->room->name,
                'link_id' => null,
                'asked_at' => $entry->created_at?->toIso8601String(),
            ])->toBase();

        if ($this->actor($request)->can(Permission::AccessLinksManage->value)) {
            $guests = GuestSession::query()
                ->where('status', GuestStatus::Pending)
                ->where('expires_at', '>', now())
                ->where('last_seen_at', '>', now()->subMinutes(RoomEntryRequest::WAITING_MINUTES))
                ->with('accessLink.room')->oldest()->limit(50)->get()
                ->map(fn (GuestSession $guest) => [
                    'id' => $guest->id,
                    'kind' => 'guest',
                    'name' => $guest->display_name,
                    'room' => $guest->accessLink->room->name ?? $guest->accessLink->name,
                    'link_id' => $guest->access_link_id,
                    'asked_at' => $guest->created_at?->toIso8601String(),
                ])->toBase();
            $waiting = $waiting->concat($guests);
        }

        return $this->ok($waiting->sortBy('asked_at')->values()->all());
    }

    /** Let a member in: for this visit, or `always` (adds them to the room's list). Requires `rooms.manage`. */
    public function approve(Request $request, RoomEntryRequest $entry, DecideEntryAction $action): JsonResponse
    {
        $request->validate(['always' => ['sometimes', 'boolean']]);

        return $this->ok(new RoomEntryRequestResource($action->approve($entry, $this->actor($request), $request->boolean('always'))), __('api.entry.approved'));
    }

    /** Turn a member away. Requires `rooms.manage`. */
    public function deny(Request $request, RoomEntryRequest $entry, DecideEntryAction $action): JsonResponse
    {
        return $this->ok(new RoomEntryRequestResource($action->deny($entry, $this->actor($request))), __('api.entry.denied'));
    }

    private function ownOnly(Request $request, RoomEntryRequest $entry): void
    {
        abort_unless($entry->user_id === $this->actor($request)->id, 404);
    }
}
