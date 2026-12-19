<?php

namespace App\Modules\Media\Http\Controllers\Api\V1;

use App\Modules\Media\Actions\IssueMediaTokenAction;
use App\Modules\Media\Http\Requests\MediaTokenRequest;
use App\Modules\Media\Services\MediaPasses;
use App\Modules\Organization\Http\Concerns\InteractsWithOrganization;
use App\Shared\Http\Controllers\ApiController;
use Illuminate\Http\JsonResponse;

/**
 * Audio, video and screen sharing in the virtual office.
 *
 * @tags Media
 */
final class MediaController extends ApiController
{
    use InteractsWithOrganization;

    /**
     * Exchanges the `pass` from the world server's `media` message for a media-server join token.
     * Connect to `url` with `token` (LiveKit). `allowed` says what you may publish there; the media
     * server enforces the same. `media_pass_invalid` (403): ask the world server for a new pass
     * (`{"type":"media_pass"}`). `media_unavailable` (503): audio/video isn't configured. Requires `office.enter`.
     */
    public function token(MediaTokenRequest $request, MediaPasses $passes, IssueMediaTokenAction $issue): JsonResponse
    {
        $pass = $passes->verify($request->validated('pass'));

        return $this->ok($issue->execute($this->actor($request), $this->organization($request)->id, $pass));
    }
}
