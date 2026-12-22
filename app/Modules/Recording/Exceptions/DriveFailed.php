<?php

namespace App\Modules\Recording\Exceptions;

use App\Shared\Exceptions\BusinessException;
use App\Shared\Integrations\Drive\DriveFailure;
use Symfony\Component\HttpFoundation\Response;

/** Google refused or could not be reached; the code says why (see DriveFailure). */
final class DriveFailed extends BusinessException
{
    public function __construct(DriveFailure $reason)
    {
        parent::__construct(__('api.recordings.'.$reason->value));
        $this->errorCode = $reason->value;
        $this->status = $reason === DriveFailure::Temporary ? Response::HTTP_SERVICE_UNAVAILABLE : Response::HTTP_CONFLICT;
    }
}
