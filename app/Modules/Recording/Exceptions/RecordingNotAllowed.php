<?php

namespace App\Modules\Recording\Exceptions;

use App\Shared\Exceptions\BusinessException;
use Symfony\Component\HttpFoundation\Response;

/** Recording is off in this room, or the member may not be in it. */
final class RecordingNotAllowed extends BusinessException
{
    protected string $errorCode = 'recording_not_allowed';

    protected int $status = Response::HTTP_FORBIDDEN;

    public function __construct()
    {
        parent::__construct(__('api.recordings.not_allowed'));
    }
}
