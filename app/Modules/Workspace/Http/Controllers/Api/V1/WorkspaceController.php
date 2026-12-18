<?php

namespace App\Modules\Workspace\Http\Controllers\Api\V1;

use App\Modules\Organization\Http\Concerns\InteractsWithOrganization;
use App\Modules\Workspace\Http\Requests\SaveWorkspaceRequest;
use App\Modules\Workspace\Http\Requests\UpdateWorkspaceMapRequest;
use App\Modules\Workspace\Http\Resources\WorkspaceResource;
use App\Modules\Workspace\Models\Workspace;
use App\Modules\Workspace\Services\WorkspaceService;
use App\Shared\Http\Controllers\ApiController;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * @tags Workspaces
 */
final class WorkspaceController extends ApiController
{
    use InteractsWithOrganization;

    public function __construct(private readonly WorkspaceService $workspaces) {}

    /**
     * Workspaces of the current organization (default first). Requires `office.enter`.
     * Organizations approved before workspaces existed get their default office on first visit.
     */
    public function index(Request $request): JsonResponse
    {
        if (! Workspace::query()->exists()) {
            $this->workspaces->provisionDefault($this->organization($request));
        }

        $workspaces = Workspace::query()->withCount('rooms')->orderByDesc('is_default')->orderBy('name')->get();

        return $this->ok(WorkspaceResource::collection($workspaces));
    }

    /** One workspace by slug. Requires `office.enter`. */
    public function show(Workspace $workspace): JsonResponse
    {
        return $this->ok(new WorkspaceResource($workspace->loadCount('rooms')));
    }

    /** Create a workspace. Requires `workspaces.manage`. */
    public function store(SaveWorkspaceRequest $request): JsonResponse
    {
        $workspace = $this->workspaces->create($request->attributesToSave(), $this->actor($request));

        return $this->created(new WorkspaceResource($workspace->loadCount('rooms')), __('api.workspaces.created'));
    }

    /** Rename / describe a workspace (the slug stays the same). Requires `workspaces.manage`. */
    public function update(SaveWorkspaceRequest $request, Workspace $workspace): JsonResponse
    {
        $workspace = $this->workspaces->update($workspace, $request->attributesToSave(), $this->actor($request));

        return $this->ok(new WorkspaceResource($workspace->loadCount('rooms')), __('api.workspaces.updated'));
    }

    /** Delete a workspace and its rooms. The default workspace can't be deleted. Requires `workspaces.manage`. */
    public function destroy(Request $request, Workspace $workspace): JsonResponse
    {
        $this->workspaces->delete($workspace, $this->actor($request));

        return $this->ok(null, __('api.workspaces.deleted'));
    }

    /** The Tiled JSON map (null until uploaded). Requires `office.enter`. */
    public function map(Workspace $workspace): JsonResponse
    {
        return $this->ok(['map' => $workspace->map_config]);
    }

    /** Upload / replace the Tiled JSON map. Requires `workspaces.manage`. */
    public function updateMap(UpdateWorkspaceMapRequest $request, Workspace $workspace): JsonResponse
    {
        $workspace = $this->workspaces->updateMap($workspace, $request->map(), $this->actor($request));

        return $this->ok(new WorkspaceResource($workspace->loadCount('rooms')), __('api.workspaces.map_updated'));
    }
}
