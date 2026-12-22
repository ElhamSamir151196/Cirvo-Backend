<?php

namespace App\Modules\Recording\Exceptions;

use App\Shared\Exceptions\BusinessException;
use Symfony\Component\HttpFoundation\Response;

/** No Google Drive is connected to the organization (or its access ended). */
final class DriveNotConnected extends BusinessException
{
    protected string $errorCode = 'drive_not_connected';

    protected int $status = Response::HTTP_CONFLICT;

    public function __construct()
    {
        parent::__construct(__('api.recordings.not_connected'));
    }
}
