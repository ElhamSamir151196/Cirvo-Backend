<?php

namespace App\Modules\Recording\Actions;

use App\Modules\Organization\Models\Organization;
use App\Modules\Recording\Enums\RecordingStatus;
use App\Modules\Recording\Exceptions\DriveFailed;
use App\Modules\Recording\Models\DriveConnection;
use App\Modules\Recording\Models\Recording;
use App\Modules\Recording\Services\DriveAccess;
use App\Shared\Integrations\Drive\Contracts\DriveGateway;
use App\Shared\Integrations\Drive\DriveFailure;
use App\Shared\Integrations\Drive\DriveFile;
use App\Shared\Integrations\Drive\Exceptions\DriveRequestFailed;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Where the upload of a recording stands, asked from Drive itself. The host's browser calls this before it
 * starts, after any problem, and at the end; safe to repeat:
 *  - a finished file is found again and never uploaded twice;
 *  - an open upload continues from the bytes Drive already has;
 *  - otherwise a new upload is opened in the recording's folder.
 */
final class PrepareUploadAction
{
    public function __construct(private readonly DriveGateway $drive, private readonly DriveAccess $access) {}

    public function execute(Recording $recording, Organization $organization): Recording
    {
        return Cache::lock('recording-upload:'.$recording->id, 90)->block(30, function () use ($recording, $organization): Recording {
            $recording->refresh();
            if ($recording->status === RecordingStatus::Uploaded) {
                return $recording;
            }

            $connection = $this->access->connection();

            try {
                $this->access->call($connection, fn (string $token) => $this->prepare($recording, $connection, $organization, $token));
            } catch (DriveRequestFailed $failure) {
                $recording->forceFill([
                    'error' => $failure->reason->value,
                    'last_activity_at' => now(),
                    ...$recording->ended_at === null || $failure->reason === DriveFailure::Temporary ? [] : ['status' => RecordingStatus::Failed],
                ])->save();

                throw new DriveFailed($failure->reason);
            }

            return $recording;
        });
    }

    private function prepare(Recording $recording, DriveConnection $connection, Organization $organization, string $token): void
    {
        $file = null;
        if ($recording->upload_url !== null) {
            $state = $this->drive->uploadState($recording->upload_url);
            if ($state !== null && ! $state->complete) {
                $this->save($recording, ['uploaded_bytes' => $state->uploadedBytes]);

                return;
            }
            $file = $state?->fileId === null ? null : $this->drive->file($token, $state->fileId);
        }

        // Drive's search can lag behind for a moment, so it only helps when the upload URL no longer works.
        $file ??= $this->drive->findFile($token, $recording->id);
        if ($file !== null) {
            $this->finish($recording, $file);

            return;
        }

        $this->save($recording, [
            'uploaded_bytes' => 0,
            'upload_url' => $this->drive->startUpload(
                $token, $recording->id, $this->fileName($recording, $organization), $recording->mime_type,
                $this->access->folderFor($connection, $token, $organization, $recording->started_at),
                (string) config('app.frontend_url'),
            ),
        ]);
    }

    /** @param  array<string, mixed>  $values */
    private function save(Recording $recording, array $values): void
    {
        $recording->forceFill([
            ...$values,
            'error' => null,
            'last_activity_at' => now(),
            // While the meeting goes on it stays "recording", even though parts are already in Drive.
            'status' => $recording->ended_at === null ? RecordingStatus::Recording : RecordingStatus::Uploading,
        ])->save();
    }

    private function finish(Recording $recording, DriveFile $file): void
    {
        $recording->forceFill([
            'status' => RecordingStatus::Uploaded,
            'error' => null,
            'drive_file_id' => $file->id,
            'drive_url' => $file->url,
            'size_bytes' => $file->size ?? $recording->size_bytes,
            'uploaded_bytes' => $file->size ?? $recording->uploaded_bytes,
            'upload_url' => null,
            'ended_at' => $recording->ended_at ?? now(),
            'last_activity_at' => now(),
        ])->save();
    }

    /** "Design critique 2026-12-22 14-05 (3f2a9c1b).webm": no two are the same, no personal data. */
    private function fileName(Recording $recording, Organization $organization): string
    {
        $title = trim((string) preg_replace('#[\s\\\\/:*?"<>|\x00-\x1F]+#u', ' ', $recording->title));
        $started = $recording->started_at->copy()->setTimezone($organization->timezone)->format('Y-m-d H-i');
        $extension = str_starts_with($recording->mime_type, 'video/mp4') ? 'mp4' : 'webm';

        return "{$title} {$started} (".Str::afterLast($recording->id, '-').").{$extension}";
    }
}
