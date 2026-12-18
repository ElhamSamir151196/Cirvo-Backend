<?php

namespace App\Modules\Messaging\Exceptions;

use App\Shared\Exceptions\BusinessException;
use Symfony\Component\HttpFoundation\Response;

/** A direct message needs another active member of the organization. */
final class RecipientUnavailable extends BusinessException
{
    protected string $errorCode = 'recipient_unavailable';

    protected int $status = Response::HTTP_UNPROCESSABLE_ENTITY;

    public function __construct()
    {
        parent::__construct(__('api.messaging.recipient_unavailable'));
    }
}
