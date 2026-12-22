<?php

namespace App\Modules\World\Http\Controllers\Api\V1;

use App\Modules\Member\Support\MemberRoles;
use App\Modules\Organization\Enums\Permission;
use App\Modules\Organization\Http\Concerns\InteractsWithOrganization;
use App\Modules\Workspace\Models\Workspace;
use App\Modules\Workspace\Services\RoomAccess;
use App\Modules\World\Services\WorldMaps;
use App\Modules\World\Services\WorldTickets;
use App\Shared\Http\Controllers\ApiController;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The virtual office for web and mobile clients.
 *
 * @tags World
 */
final class WorldController extends ApiController
{
    use InteractsWithOrganization;

    public function __construct(
        private readonly WorldMaps $maps,
        private readonly WorldTickets $tickets,
        private readonly RoomAccess $access,
        private readonly MemberRoles $roles,
    ) {}

    /**
     * The walkable office of a workspace: size, `collision` rows (`#` blocked, `.` floor), rooms with their
     * tile `area` and `can_enter` for you, furniture and the spawn tile. Generated from the rooms until a
     * Tiled map is uploaded. `version` changes whenever any of it changes. Requires `office.enter`.
     */
    public function show(Request $request, Workspace $workspace): JsonResponse
    {
        $map = $this->maps->for($workspace)->toArray();
        $enterable = $this->enterable($request, $workspace);

        $map['rooms'] = array_map(fn (array $room) => [...$room, 'can_enter' => in_array($room['id'], $enterable, true)], $map['rooms']);

        return $this->ok([
            'workspace' => ['id' => $workspace->id, 'slug' => $workspace->slug, 'name' => $workspace->name],
            ...$map,
        ]);
    }

    /**
     * A one-time ticket (valid 60 seconds) to connect to the world server at `url`: open the WebSocket
     * and send `{"type":"auth","ticket":"…"}` first. Requires `office.enter`.
     */
    public function ticket(Request $request, Workspace $workspace): JsonResponse
    {
        $user = $this->actor($request);

        return $this->ok($this->tickets->issue(
            $user,
            $workspace,
            $this->roles->of($user, $workspace->organization_id),
            $this->enterable($request, $workspace),
            $user->can(Permission::RecordingsCreate->value),
        ));
    }

    /** @return list<string> */
    private function enterable(Request $request, Workspace $workspace): array
    {
        return $this->access->enterableIds($this->actor($request), $workspace->rooms()->get())->values()->all();
    }
}
