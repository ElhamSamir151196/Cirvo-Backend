<?php

namespace App\Modules\Recording\Actions;

use App\Models\User;
use App\Modules\Audit\Enums\AuditAction;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Recording\Enums\RecordingStatus;
use App\Modules\Recording\Exceptions\RecordingNotAllowed;
use App\Modules\Recording\Models\Recording;
use App\Modules\Schedule\Enums\SessionStatus;
use App\Modules\Schedule\Models\ScheduledSession;
use App\Modules\Workspace\Models\Room;
use App\Modules\Workspace\Services\RoomAccess;
use Illuminate\Support\Facades\DB;

/**
 * Registers a recording when the host starts it. Only in rooms where everyone is in one conversation
 * (meeting, guest) and whose access rules allow recording. Named after the session running there, if any.
 */
final class StartRecordingAction
{
    public function __construct(private readonly RoomAccess $access, private readonly AuditLogger $audit) {}

    public function execute(User $host, string $roomId, string $mimeType): Recording
    {
        $room = Room::query()->find($roomId);
        if ($room === null || ! $room->allowsRecording() || ! $this->access->canEnter($host, $room)) {
            throw new RecordingNotAllowed;
        }

        $session = ScheduledSession::query()
            ->where('room_id', $room->id)
            ->where('status', '!=', SessionStatus::Cancelled)
            ->where('starts_at', '<=', now()->addMinutes(15))
            ->where('ends_at', '>=', now())
            ->orderBy('starts_at')
            ->first();

        return DB::transaction(function () use ($host, $room, $session, $mimeType): Recording {
            $recording = Recording::query()->create([
                'room_id' => $room->id,
                'scheduled_session_id' => $session?->id,
                'host_id' => $host->id,
                'title' => $session->title ?? $room->name,
                'mime_type' => $mimeType,
                'status' => RecordingStatus::Recording,
                'started_at' => now(),
                'last_activity_at' => now(),
            ]);
            $recording->participants()->attach($host->id);
            $this->audit->record(AuditAction::RecordingStarted, $recording, $recording->title, actor: $host);

            return $recording;
        });
    }
}
