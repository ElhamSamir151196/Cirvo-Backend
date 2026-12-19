<?php

namespace App\Modules\SuperAdmin\Exceptions;

use App\Shared\Exceptions\BusinessException;
use Symfony\Component\HttpFoundation\Response;

/** Suspend needs an active company or account; reactivate needs a suspended one. */
final class InvalidStatusChange extends BusinessException
{
    protected string $errorCode = 'invalid_status_change';

    protected int $status = Response::HTTP_CONFLICT;

    public function __construct(string $messageKey)
    {
        parent::__construct(__($messageKey));
    }
}
