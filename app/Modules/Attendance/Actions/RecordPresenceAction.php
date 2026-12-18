<?php

namespace App\Modules\Attendance\Actions;

use App\Models\User;
use App\Modules\Attendance\Enums\EventSource;
use App\Modules\Attendance\Enums\PresenceEventType;
use App\Modules\Attendance\Models\AttendanceEvent;
use App\Modules\Attendance\Services\AttendanceService;
use Illuminate\Support\Carbon;

/**
 * Stores one presence signal with the SERVER's time. A retried signal (same `event_id`) is stored once.
 * Joins, leaves, breaks and idle changes refresh the member's current sessions right away; plain
 * heartbeats are folded in by the next recalculation (5-minute command or when a screen is opened).
 */
final class RecordPresenceAction
{
    public function __construct(private readonly AttendanceService $attendance) {}

    public function execute(User $user, PresenceEventType $type, string $connectionId, EventSource $source, ?string $eventId = null, ?string $clientTime = null): AttendanceEvent
    {
        if ($eventId !== null && ($existing = AttendanceEvent::query()->where('user_id', $user->id)->where('client_event_id', $eventId)->first())) {
            return $existing;
        }

        $event = AttendanceEvent::query()->create([
            'user_id' => $user->id,
            'connection_id' => $connectionId,
            'type' => $type,
            'source' => $source,
            'occurred_at' => Carbon::now(),
            'client_time' => $clientTime === null ? null : Carbon::parse($clientTime),
            'client_event_id' => $eventId,
        ]);

        if ($type !== PresenceEventType::Heartbeat) {
            $this->attendance->refreshUserNow($user->id);
        }

        return $event;
    }
}
