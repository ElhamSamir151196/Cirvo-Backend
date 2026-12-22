<?php

namespace App\Modules\Recording\Http\Resources;

use App\Modules\Recording\Models\Recording;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A row of the Recordings screen. `drive_url` opens for people who have access to the folder in Google
 * Drive: recordings are never made public. `upload_url` is only in the host's own upload answers.
 *
 * @mixin Recording
 */
final class RecordingResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'host' => $this->host === null ? null : ['id' => $this->host->id, 'name' => $this->host->name],
            'room' => $this->room === null ? null : ['id' => $this->room->id, 'name' => $this->room->name],
            'status' => $this->status->value,
            'error' => $this->error,
            'attempts' => $this->attempts,
            'started_at' => $this->started_at->toIso8601String(),
            'duration_seconds' => $this->duration_seconds,
            'size_bytes' => $this->size_bytes,
            'uploaded_bytes' => $this->uploaded_bytes,
            'drive_url' => $this->drive_url,
            'waiting_for_host' => $this->waitsForHost(),
            'is_host' => $this->host_id === $request->user()?->getAuthIdentifier(),
        ];
    }
}
