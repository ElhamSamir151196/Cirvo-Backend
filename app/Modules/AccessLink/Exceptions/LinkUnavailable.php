<?php

namespace App\Modules\AccessLink\Exceptions;

use App\Shared\Exceptions\BusinessException;
use Symfony\Component\HttpFoundation\Response;

/** The link was revoked, expired or already used. */
final class LinkUnavailable extends BusinessException
{
    protected string $errorCode = 'link_unavailable';

    protected int $status = Response::HTTP_GONE;

    public function __construct()
    {
        parent::__construct(__('api.links.unavailable'));
    }
}
