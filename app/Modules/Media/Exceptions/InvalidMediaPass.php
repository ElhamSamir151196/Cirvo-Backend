<?php

namespace App\Modules\Media\Exceptions;

use App\Shared\Exceptions\BusinessException;
use Symfony\Component\HttpFoundation\Response;

/**
 * The media pass is expired, forged, someone else's, or for a conversation the member can't join
 * (anymore). The client asks the world server for a fresh pass.
 */
final class InvalidMediaPass extends BusinessException
{
    protected string $errorCode = 'media_pass_invalid';

    protected int $status = Response::HTTP_FORBIDDEN;

    public function __construct()
    {
        parent::__construct(__('api.media.pass_invalid'));
    }
}
