<?php

namespace App\Modules\Media\Http\Controllers\Api\V1;

use App\Modules\Media\Http\Requests\MediaLeftRequest;
use App\Modules\Media\Jobs\RemoveMediaParticipant;
use App\Modules\Media\Services\MediaRooms;
use App\Shared\Http\Controllers\ApiController;
use Illuminate\Http\JsonResponse;

/**
 * Service-to-service API for the world server (`Authorization: Bearer {WORLD_SERVICE_KEY}`).
 *
 * @tags Media (internal)
 */
final class InternalMediaController extends ApiController
{
    /** Members left a conversation (walked away, left the room, closed the office): disconnect them from its media room. */
    public function left(MediaLeftRequest $request): JsonResponse
    {
        $events = $request->validated('events');

        /** @var array{user_id: string, organization_id: string, workspace_id: string, space: string} $event */
        foreach ($events as $event) {
            RemoveMediaParticipant::dispatch(MediaRooms::name($event['organization_id'], $event['workspace_id'], $event['space']), $event['user_id']);
        }

        return $this->ok(['queued' => count($events)]);
    }
}
