<?php

namespace App\Modules\Media\Exceptions;

use App\Shared\Exceptions\BusinessException;
use Symfony\Component\HttpFoundation\Response;

/** Audio and video aren't configured on this installation (no media provider credentials). */
final class MediaUnavailable extends BusinessException
{
    protected string $errorCode = 'media_unavailable';

    protected int $status = Response::HTTP_SERVICE_UNAVAILABLE;

    public function __construct()
    {
        parent::__construct(__('api.media.unavailable'));
    }
}
