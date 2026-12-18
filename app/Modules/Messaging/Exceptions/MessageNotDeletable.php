<?php

namespace App\Modules\Messaging\Exceptions;

use App\Shared\Exceptions\BusinessException;
use Symfony\Component\HttpFoundation\Response;

/** Only the author or a moderator can delete a message. */
final class MessageNotDeletable extends BusinessException
{
    protected string $errorCode = 'message_not_deletable';

    protected int $status = Response::HTTP_FORBIDDEN;

    public function __construct()
    {
        parent::__construct(__('api.messaging.not_deletable'));
    }
}
