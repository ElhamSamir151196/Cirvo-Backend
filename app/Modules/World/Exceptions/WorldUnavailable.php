<?php

namespace App\Modules\World\Exceptions;

use App\Shared\Exceptions\BusinessException;
use Symfony\Component\HttpFoundation\Response;

/** The world server isn't configured on this installation (no WORLD_TICKET_SECRET / WORLD_SERVICE_KEY). */
final class WorldUnavailable extends BusinessException
{
    protected string $errorCode = 'world_unavailable';

    protected int $status = Response::HTTP_SERVICE_UNAVAILABLE;

    public function __construct()
    {
        parent::__construct(__('api.world.unavailable'));
    }
}
