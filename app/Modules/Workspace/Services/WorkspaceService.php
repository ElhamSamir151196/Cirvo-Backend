<?php

namespace App\Modules\Workspace\Services;

use App\Models\User;
use App\Modules\Audit\Enums\AuditAction;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Organization\Models\Organization;
use App\Modules\Workspace\Enums\RoomColor;
use App\Modules\Workspace\Enums\RoomType;
use App\Modules\Workspace\Exceptions\WorkspaceProtected;
use App\Modules\Workspace\Models\Workspace;
use App\Shared\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;

/** Create / update / delete workspaces and their map. Every change is audited. */
final class WorkspaceService
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly TenantContext $tenant,
    ) {}

    /**
     * Gives a newly approved organization its first office: a default workspace with a public Lobby.
     * Runs outside a request's tenant context (platform review), so it enters the organization itself.
     */
    public function provisionDefault(Organization $organization, ?User $actor = null): Workspace
    {
        return $this->tenant->runAs($organization->id, function () use ($organization, $actor): Workspace {
            $existing = Workspace::query()->where('is_default', true)->first();

            if ($existing !== null) {
                return $existing;
            }

            return DB::transaction(function () use ($organization, $actor): Workspace {
                $workspace = Workspace::query()->create(['name' => $organization->name, 'is_default' => true]);
                $workspace->rooms()->create(['name' => 'Lobby', 'type' => RoomType::Lobby, 'color' => RoomColor::Blue]);

                $this->audit->record(AuditAction::WorkspaceCreated, $workspace, $workspace->name, actor: $actor, organizationId: $organization->id);

                return $workspace;
            });
        });
    }

    /**
     * @param  array{name: string, description?: ?string}  $data
     */
    public function create(array $data, User $actor): Workspace
    {
        return DB::transaction(function () use ($data, $actor): Workspace {
            $workspace = Workspace::query()->create($data);
            $this->audit->record(AuditAction::WorkspaceCreated, $workspace, $workspace->name, actor: $actor);

            return $workspace;
        });
    }

    /**
     * @param  array{name?: string, description?: ?string}  $data
     */
    public function update(Workspace $workspace, array $data, User $actor): Workspace
    {
        return DB::transaction(function () use ($workspace, $data, $actor): Workspace {
            $before = $workspace->only(array_keys($data));
            $workspace->update($data);
            $changed = array_keys($workspace->getChanges());

            if (array_diff($changed, ['updated_at']) !== []) {
                $this->audit->record(AuditAction::WorkspaceUpdated, $workspace, $workspace->name, $before, $workspace->only(array_keys($data)), actor: $actor);
            }

            return $workspace;
        });
    }

    /**
     * Stores the Tiled JSON map. The audit entry keeps only its size, not the whole map.
     *
     * @param  array<string, mixed>  $map
     */
    public function updateMap(Workspace $workspace, array $map, User $actor): Workspace
    {
        return DB::transaction(function () use ($workspace, $map, $actor): Workspace {
            $before = $workspace->mapSize();
            $workspace->update(['map_config' => $map]);
            $this->audit->record(AuditAction::WorkspaceMapUpdated, $workspace, $workspace->name, $before === null ? null : $before, $workspace->mapSize(), actor: $actor);

            return $workspace;
        });
    }

    public function delete(Workspace $workspace, User $actor): void
    {
        if ($workspace->is_default) {
            throw new WorkspaceProtected;
        }

        DB::transaction(function () use ($workspace, $actor): void {
            $workspace->delete();
            $this->audit->record(AuditAction::WorkspaceDeleted, $workspace, $workspace->name, actor: $actor);
        });
    }
}
