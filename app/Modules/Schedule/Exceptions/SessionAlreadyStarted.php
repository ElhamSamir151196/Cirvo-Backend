<?php

namespace App\Modules\Schedule\Exceptions;

use App\Shared\Exceptions\BusinessException;
use Symfony\Component\HttpFoundation\Response;

/** Started sessions are history: they can't be cancelled or restored (attendance corrections come in Phase 5). */
final class SessionAlreadyStarted extends BusinessException
{
    protected string $errorCode = 'session_already_started';

    protected int $status = Response::HTTP_CONFLICT;

    public function __construct()
    {
        parent::__construct(__('api.schedules.session_started'));
    }
}
