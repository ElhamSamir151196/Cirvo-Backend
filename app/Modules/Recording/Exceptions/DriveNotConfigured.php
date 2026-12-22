<?php

namespace App\Modules\Recording\Exceptions;

use App\Shared\Exceptions\BusinessException;
use Symfony\Component\HttpFoundation\Response;

/** This installation has no Google OAuth client. */
final class DriveNotConfigured extends BusinessException
{
    protected string $errorCode = 'drive_not_configured';

    protected int $status = Response::HTTP_SERVICE_UNAVAILABLE;

    public function __construct()
    {
        parent::__construct(__('api.recordings.not_configured'));
    }
}
