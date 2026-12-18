<?php

namespace App\Modules\Attendance\Http\Controllers\Api\V1;

use App\Modules\Attendance\Actions\RecordPresenceAction;
use App\Modules\Attendance\Enums\EventSource;
use App\Modules\Attendance\Enums\PresenceEventType;
use App\Modules\Attendance\Http\Requests\PresenceRequest;
use App\Modules\Organization\DTOs\OrganizationSettings;
use App\Modules\Organization\Http\Concerns\InteractsWithOrganization;
use App\Shared\Http\Controllers\ApiController;
use Illuminate\Http\JsonResponse;

/**
 * Presence signals from the web and mobile apps while a member is in the office.
 *
 * @tags Attendance
 */
final class PresenceController extends ApiController
{
    use InteractsWithOrganization;

    public function __construct(private readonly RecordPresenceAction $presence) {}

    /**
     * Record one presence signal: `joined` when the office opens, `heartbeat` every
     * `heartbeat_interval_seconds` (returned here), `left` when it closes, `break_started` / `break_ended`,
     * `idle_started` / `idle_ended`. One `connection_id` per tab or device. The server's clock is used;
     * `client_time` is kept for diagnostics only. Retries with the same `event_id` are stored once.
     * Requires `office.enter`.
     */
    public function store(PresenceRequest $request): JsonResponse
    {
        $organization = $this->organization($request);
        $event = $this->presence->execute(
            $this->actor($request),
            PresenceEventType::from((string) $request->input('type')),
            (string) $request->input('connection_id'),
            EventSource::from((string) $request->input('source', 'web')),
            $request->input('event_id'),
            $request->input('client_time'),
        );

        return $this->ok([
            'received_at' => $event->occurred_at->toIso8601ZuluString(),
            'heartbeat_interval_seconds' => (int) OrganizationSettings::fromOrganization($organization)->attendance['heartbeat_interval_seconds'],
        ]);
    }
}
