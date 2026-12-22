<?php

namespace App\Modules\Recording\Actions;

use App\Modules\Organization\Enums\MemberStatus;
use App\Modules\Organization\Models\OrganizationMember;
use App\Modules\Recording\Enums\RecordingStatus;
use App\Modules\Recording\Models\Recording;
use Illuminate\Support\Facades\DB;

/** What the host's browser reports while it records and uploads. An uploaded recording no longer changes. */
final class UpdateRecordingAction
{
    /** @param  list<string>  $participantIds  people in the room; anyone who isn't an active member (guests) is left out */
    public function finish(Recording $recording, int $durationSeconds, int $sizeBytes, array $participantIds): Recording
    {
        return DB::transaction(function () use ($recording, $durationSeconds, $sizeBytes, $participantIds): Recording {
            $locked = Recording::query()->lockForUpdate()->findOrFail($recording->id);
            if ($locked->status === RecordingStatus::Uploaded) {
                return $locked;
            }

            $locked->forceFill([
                'status' => $locked->status === RecordingStatus::Recording ? RecordingStatus::Pending : $locked->status,
                'ended_at' => $locked->ended_at ?? now(),
                'duration_seconds' => $durationSeconds,
                'size_bytes' => $sizeBytes,
                'last_activity_at' => now(),
            ])->save();

            $locked->participants()->syncWithoutDetaching(
                OrganizationMember::query()->where('status', MemberStatus::Active)->whereIn('user_id', $participantIds)->pluck('user_id'),
            );

            return $locked;
        });
    }

    public function progress(Recording $recording, int $uploadedBytes, ?RecordingStatus $status, ?string $error): Recording
    {
        return DB::transaction(function () use ($recording, $uploadedBytes, $status, $error): Recording {
            $locked = Recording::query()->lockForUpdate()->findOrFail($recording->id);
            if ($locked->status === RecordingStatus::Uploaded) {
                return $locked;
            }

            $locked->forceFill(['uploaded_bytes' => $uploadedBytes, 'last_activity_at' => now()]);
            // Until the meeting ends it stays "recording".
            if ($status !== null && $locked->ended_at !== null) {
                $locked->forceFill([
                    'status' => $status,
                    'error' => $status === RecordingStatus::Uploading ? null : $error,
                    'attempts' => $status === RecordingStatus::Retrying ? $locked->attempts + 1 : $locked->attempts,
                ]);
            }
            $locked->save();

            return $locked;
        });
    }
}
