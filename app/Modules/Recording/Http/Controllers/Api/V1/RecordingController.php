<?php

namespace App\Modules\Recording\Http\Controllers\Api\V1;

use App\Modules\Organization\Enums\Permission;
use App\Modules\Organization\Http\Concerns\InteractsWithOrganization;
use App\Modules\Recording\Actions\PrepareUploadAction;
use App\Modules\Recording\Actions\StartRecordingAction;
use App\Modules\Recording\Actions\UpdateRecordingAction;
use App\Modules\Recording\Enums\RecordingStatus;
use App\Modules\Recording\Http\Resources\RecordingResource;
use App\Modules\Recording\Models\Recording;
use App\Shared\Http\Controllers\ApiController;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Room recordings. The host's browser makes the file and sends it straight to the organization's Google
 * Drive; the API opens the upload and keeps track of it.
 *
 * @tags Recordings
 */
final class RecordingController extends ApiController
{
    use InteractsWithOrganization;

    /**
     * Recordings, newest first. Admins (`settings.manage`) see all of them, others the ones they hosted or
     * took part in. `waiting_for_host`: the file is still on the host's computer, which hasn't been heard
     * from for a few minutes. Requires `recordings.view`.
     */
    public function index(Request $request): JsonResponse
    {
        $user = $this->actor($request);

        $recordings = Recording::query()
            ->with(['host', 'room'])
            ->unless($user->can(Permission::SettingsManage->value), fn (Builder $query) => $query->visibleTo($user))
            ->orderByDesc('started_at')
            ->orderByDesc('id')
            ->paginate(min(max($request->integer('per_page', 25), 1), 100));

        return $this->ok(RecordingResource::collection($recordings));
    }

    /**
     * Register a recording you are starting in a room. The room must allow recording
     * (`recording_not_allowed` 403 otherwise). Requires `recordings.create`.
     */
    public function store(Request $request, StartRecordingAction $start): JsonResponse
    {
        $data = $request->validate([
            'room_id' => ['required', 'uuid'],
            'mime_type' => ['required', 'string', 'max:100', 'regex:#^video/(webm|mp4)(;[a-zA-Z0-9 =,."-]*)?$#'],
        ]);

        return $this->created(new RecordingResource($start->execute($this->actor($request), $data['room_id'], $data['mime_type'])->load(['host', 'room'])));
    }

    /** The recording ended (host only). `participant_ids`: the people who were in the room. */
    public function finish(Request $request, Recording $recording, UpdateRecordingAction $update): JsonResponse
    {
        $this->hostOnly($request, $recording);
        $data = $request->validate([
            'duration_seconds' => ['required', 'integer', 'min:0', 'max:86400'],
            'size_bytes' => ['required', 'integer', 'min:0'],
            'participant_ids' => ['present', 'array', 'max:500'],
            'participant_ids.*' => ['uuid'],
        ]);

        return $this->ok(new RecordingResource($update->finish($recording, $data['duration_seconds'], $data['size_bytes'], $data['participant_ids'])->load(['host', 'room'])));
    }

    /** Upload progress, or why it stopped (host only). `retrying` counts as another attempt. */
    public function progress(Request $request, Recording $recording, UpdateRecordingAction $update): JsonResponse
    {
        $this->hostOnly($request, $recording);
        $data = $request->validate([
            'uploaded_bytes' => ['required', 'integer', 'min:0'],
            'status' => ['sometimes', Rule::in([RecordingStatus::Uploading->value, RecordingStatus::Retrying->value, RecordingStatus::Failed->value])],
            'error' => ['nullable', 'string', 'max:40', 'alpha_dash'],
        ]);

        return $this->ok(new RecordingResource($update->progress(
            $recording, $data['uploaded_bytes'], isset($data['status']) ? RecordingStatus::from($data['status']) : null, $data['error'] ?? null,
        )->load(['host', 'room'])));
    }

    /**
     * Where to send the file and from which byte (host only). Call it before uploading, after a problem and
     * once everything was sent; `status` = `uploaded` means Drive has the whole file. Send parts to
     * `upload_url` as Google's resumable uploads describe. `drive_not_connected` (409): keep the file and
     * try again later. `drive_revoked`, `drive_full`, `drive_denied` (409), `drive_unavailable` (503).
     */
    public function upload(Request $request, Recording $recording, PrepareUploadAction $prepare): JsonResponse
    {
        $this->hostOnly($request, $recording);
        $prepared = $prepare->execute($recording, $this->organization($request));

        return $this->ok([
            'status' => $prepared->status->value,
            'upload_url' => $prepared->upload_url,
            'uploaded_bytes' => $prepared->uploaded_bytes,
        ]);
    }

    private function hostOnly(Request $request, Recording $recording): void
    {
        abort_unless($recording->host_id === $this->actor($request)->id, 404);
    }
}
