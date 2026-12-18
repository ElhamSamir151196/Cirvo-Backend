<?php

namespace App\Modules\Messaging\Exceptions;

use App\Shared\Exceptions\BusinessException;
use Symfony\Component\HttpFoundation\Response;

/** The default channel is for everyone and can't be archived or limited. */
final class DefaultChannelLocked extends BusinessException
{
    protected string $errorCode = 'default_channel_locked';

    protected int $status = Response::HTTP_CONFLICT;

    public function __construct()
    {
        parent::__construct(__('api.messaging.default_locked'));
    }
}
