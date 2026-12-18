<?php

namespace App\Modules\Member\Exceptions;

use App\Shared\Exceptions\BusinessException;
use Symfony\Component\HttpFoundation\Response;

/** An invitation SMS was sent less than a minute ago. */
final class InvitationResendTooSoon extends BusinessException
{
    protected string $errorCode = 'invitation_resend_too_soon';

    protected int $status = Response::HTTP_TOO_MANY_REQUESTS;

    public function __construct()
    {
        parent::__construct(__('api.members.invitation_resend_too_soon'));
    }
}
