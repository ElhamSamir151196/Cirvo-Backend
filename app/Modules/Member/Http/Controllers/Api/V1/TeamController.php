<?php

namespace App\Modules\Member\Http\Controllers\Api\V1;

use App\Modules\Member\Http\Requests\SaveTeamRequest;
use App\Modules\Member\Http\Resources\TeamResource;
use App\Modules\Member\Models\Team;
use App\Modules\Member\Services\TeamService;
use App\Modules\Organization\Http\Concerns\InteractsWithOrganization;
use App\Shared\Http\Controllers\ApiController;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * @tags Teams
 */
final class TeamController extends ApiController
{
    use InteractsWithOrganization;

    public function __construct(private readonly TeamService $teams) {}

    /** Teams of the current organization with member counts. Requires `members.view`. */
    public function index(): JsonResponse
    {
        return $this->ok(TeamResource::collection(Team::query()->withCount('memberships')->orderBy('name')->get()));
    }

    /** Create a team. Requires `members.manage`. */
    public function store(SaveTeamRequest $request): JsonResponse
    {
        return $this->created(new TeamResource($this->teams->create($request->name(), $this->actor($request))), __('api.teams.created'));
    }

    /** Rename a team (its slug stays the same). Requires `members.manage`. */
    public function update(SaveTeamRequest $request, Team $team): JsonResponse
    {
        return $this->ok(new TeamResource($this->teams->rename($team, $request->name(), $this->actor($request))), __('api.teams.updated'));
    }

    /** Delete a team; its members become "no team". Requires `members.manage`. */
    public function destroy(Request $request, Team $team): JsonResponse
    {
        $this->teams->delete($team, $this->actor($request));

        return $this->ok(null, __('api.teams.deleted'));
    }
}
