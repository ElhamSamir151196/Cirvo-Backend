<?php

namespace App\Modules\AccessLink\Exceptions;

use App\Shared\Exceptions\BusinessException;
use Symfony\Component\HttpFoundation\Response;

/** The guest was already let in or turned away. */
final class GuestNotPending extends BusinessException
{
    protected string $errorCode = 'guest_not_pending';

    protected int $status = Response::HTTP_CONFLICT;

    public function __construct()
    {
        parent::__construct(__('api.links.guest_not_pending'));
    }
}
