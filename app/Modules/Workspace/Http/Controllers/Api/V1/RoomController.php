<?php

namespace App\Modules\Workspace\Http\Controllers\Api\V1;

use App\Modules\Organization\Enums\Permission;
use App\Modules\Organization\Http\Concerns\InteractsWithOrganization;
use App\Modules\Workspace\Http\Requests\SaveRoomRequest;
use App\Modules\Workspace\Http\Requests\SyncRoomMembersRequest;
use App\Modules\Workspace\Http\Requests\UpdateRoomRulesRequest;
use App\Modules\Workspace\Http\Resources\RoomResource;
use App\Modules\Workspace\Models\Room;
use App\Modules\Workspace\Models\Workspace;
use App\Modules\Workspace\Services\RoomAccess;
use App\Modules\Workspace\Services\RoomService;
use App\Shared\Http\Controllers\ApiController;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * Rooms of a workspace. URLs: /workspaces/{workspace:slug}/rooms/{room:slug}.
 *
 * @tags Rooms
 */
final class RoomController extends ApiController
{
    use InteractsWithOrganization;

    public function __construct(
        private readonly RoomService $rooms,
        private readonly RoomAccess $access,
    ) {}

    /**
     * Rooms with `can_enter` for the signed-in member. Room managers also get each private
     * room's member list. Requires `office.enter`.
     */
    public function index(Request $request, Workspace $workspace): JsonResponse
    {
        $query = $workspace->rooms();

        if ($this->canManage($request)) {
            $query->with(['members' => fn ($members) => $members->orderBy('name')]);
        }

        return $this->ok(RoomResource::collection($this->withAccess($request, $query->get())));
    }

    /** One room. Requires `office.enter`. */
    public function show(Request $request, Workspace $workspace, Room $room): JsonResponse
    {
        if ($this->canManage($request)) {
            $room->load('members');
        }

        return $this->ok(new RoomResource($this->withAccess($request, collect([$room]))->first()));
    }

    /** Create a room ("New room" modal). Requires `rooms.manage`. */
    public function store(SaveRoomRequest $request, Workspace $workspace): JsonResponse
    {
        $room = $this->rooms->create($workspace, $request->attributesToSave(), $this->actor($request));

        return $this->created($this->resource($request, $room), __('api.rooms.created'));
    }

    /** Edit name, type, color, capacity or map area. Requires `rooms.manage`. */
    public function update(SaveRoomRequest $request, Workspace $workspace, Room $room): JsonResponse
    {
        $room = $this->rooms->update($room, $request->attributesToSave(), $this->actor($request));

        return $this->ok($this->resource($request, $room), __('api.rooms.updated'));
    }

    /** Save the access rules ("Access rules" modal). Requires `rooms.manage`. */
    public function updateRules(UpdateRoomRulesRequest $request, Workspace $workspace, Room $room): JsonResponse
    {
        $room = $this->rooms->updateRules($room, $request->rulesData(), $this->actor($request));

        return $this->ok($this->resource($request, $room), __('api.rooms.rules_saved'));
    }

    /** Replace who may enter a private room. Requires `rooms.manage`. */
    public function syncMembers(SyncRoomMembersRequest $request, Workspace $workspace, Room $room): JsonResponse
    {
        $room = $this->rooms->syncMembers($room, $request->userIds(), $this->actor($request));

        return $this->ok($this->resource($request, $room), __('api.rooms.members_saved'));
    }

    /** Delete a room. Requires `rooms.manage`. */
    public function destroy(Request $request, Workspace $workspace, Room $room): JsonResponse
    {
        $this->rooms->delete($room, $this->actor($request));

        return $this->ok(null, __('api.rooms.deleted'));
    }

    private function canManage(Request $request): bool
    {
        return $this->actor($request)->hasPermissionTo(Permission::RoomsManage->value);
    }

    private function resource(Request $request, Room $room): RoomResource
    {
        return new RoomResource($this->withAccess($request, collect([$room->load('members')]))->first());
    }

    /**
     * @param  Collection<int, Room>  $rooms
     * @return Collection<int, Room>
     */
    private function withAccess(Request $request, Collection $rooms): Collection
    {
        $allowed = $this->access->enterableIds($this->actor($request), $rooms);

        return $rooms->each(fn (Room $room) => $room->setAttribute('can_enter', $allowed->contains($room->id)));
    }
}
