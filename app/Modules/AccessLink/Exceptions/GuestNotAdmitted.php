<?php

namespace App\Modules\AccessLink\Exceptions;

use App\Shared\Exceptions\BusinessException;
use Symfony\Component\HttpFoundation\Response;

/** The guest is still waiting for the host, or was turned away. */
final class GuestNotAdmitted extends BusinessException
{
    protected string $errorCode = 'guest_not_admitted';

    protected int $status = Response::HTTP_FORBIDDEN;

    public function __construct()
    {
        parent::__construct(__('api.links.guest_not_admitted'));
    }
}
