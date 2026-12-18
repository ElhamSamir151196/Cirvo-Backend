<?php

namespace App\Modules\AccessLink\Exceptions;

use App\Shared\Exceptions\BusinessException;
use Symfony\Component\HttpFoundation\Response;

/** The guest link reached its participant limit. */
final class LinkFull extends BusinessException
{
    protected string $errorCode = 'link_full';

    protected int $status = Response::HTTP_CONFLICT;

    public function __construct()
    {
        parent::__construct(__('api.links.full'));
    }
}
