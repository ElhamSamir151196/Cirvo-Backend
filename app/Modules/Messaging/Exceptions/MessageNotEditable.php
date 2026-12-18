<?php

namespace App\Modules\Messaging\Exceptions;

use App\Shared\Exceptions\BusinessException;
use Symfony\Component\HttpFoundation\Response;

/** Only the author can edit a message, and only for a short time after sending it. */
final class MessageNotEditable extends BusinessException
{
    protected string $errorCode = 'message_not_editable';

    protected int $status = Response::HTTP_FORBIDDEN;

    public function __construct()
    {
        parent::__construct(__('api.messaging.not_editable'));
    }
}
