<?php

namespace App\Modules\Recording\Exceptions;

use App\Shared\Exceptions\BusinessException;
use Symfony\Component\HttpFoundation\Response;

/** The answer from Google does not belong to a connection this member started. */
final class DriveStateInvalid extends BusinessException
{
    protected string $errorCode = 'drive_state_invalid';

    protected int $status = Response::HTTP_UNPROCESSABLE_ENTITY;

    public function __construct()
    {
        parent::__construct(__('api.recordings.state_invalid'));
    }
}
