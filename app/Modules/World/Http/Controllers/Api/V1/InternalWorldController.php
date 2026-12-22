<?php

namespace App\Modules\World\Http\Controllers\Api\V1;

use App\Models\User;
use App\Modules\AccessLink\Services\GuestAccess;
use App\Modules\Attendance\Actions\RecordPresenceAction;
use App\Modules\Attendance\Enums\EventSource;
use App\Modules\Attendance\Enums\PresenceEventType;
use App\Modules\Organization\DTOs\OrganizationSettings;
use App\Modules\Organization\Enums\MemberStatus;
use App\Modules\Organization\Models\Organization;
use App\Modules\Organization\Models\OrganizationMember;
use App\Modules\Workspace\Models\Workspace;
use App\Modules\World\Http\Requests\WorldPresenceRequest;
use App\Modules\World\Services\WorldMaps;
use App\Shared\Http\Controllers\ApiController;
use App\Shared\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;

/**
 * Service-to-service API for the world server (`Authorization: Bearer {WORLD_SERVICE_KEY}`).
 * Not for apps: they use the ticket flow.
 *
 * @tags World (internal)
 */
final class InternalWorldController extends ApiController
{
    public function __construct(private readonly TenantContext $tenant, private readonly WorldMaps $maps, private readonly GuestAccess $guests) {}

    /** The world model of a workspace by id, with its organization, heartbeat interval and the guests who may be inside. */
    public function workspace(string $workspace): JsonResponse
    {
        $model = Workspace::query()->withoutGlobalScopes()->findOrFail($workspace);
        $organization = Organization::query()->findOrFail($model->organization_id);

        $map = $this->tenant->runAs($model->organization_id, fn () => $this->maps->for($model)->toArray());

        return $this->ok([
            'workspace' => ['id' => $model->id, 'organization_id' => $model->organization_id, 'slug' => $model->slug, 'name' => $model->name],
            'heartbeat_interval_seconds' => (int) OrganizationSettings::fromOrganization($organization)->attendance['heartbeat_interval_seconds'],
            'guests' => $this->tenant->runAs($model->organization_id, fn () => $this->guests->insideIds($model->id)),
            ...$map,
        ]);
    }

    /**
     * Presence observed by the world server, in order: `joined` when a connection is accepted, `heartbeat`
     * while it stays alive, `left` when it closes, `idle_started` / `idle_ended`. Stored with the server's
     * clock as source `world`; retried events (same `event_id`) are stored once. Signals of people who are
     * no longer active members are ignored.
     */
    public function presence(WorldPresenceRequest $request, RecordPresenceAction $record): JsonResponse
    {
        $stored = 0;
        $ignored = 0;

        /** @var array{event_id: string, user_id: string, organization_id: string, connection_id: string, type: string} $event */
        foreach ($request->validated('events') as $event) {
            $active = OrganizationMember::query()->withoutGlobalScopes()
                ->where('organization_id', $event['organization_id'])
                ->where('user_id', $event['user_id'])
                ->where('status', MemberStatus::Active)
                ->exists();
            $user = $active ? User::query()->find($event['user_id']) : null;

            if ($user === null) {
                $ignored++;

                continue;
            }

            $this->tenant->runAs($event['organization_id'], fn () => $record->execute(
                $user,
                PresenceEventType::from($event['type']),
                $event['connection_id'],
                EventSource::World,
                $event['event_id'],
            ));
            $stored++;
        }

        return $this->ok(['stored' => $stored, 'ignored' => $ignored]);
    }
}
