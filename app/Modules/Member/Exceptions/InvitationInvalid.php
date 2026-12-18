<?php

namespace App\Modules\Member\Exceptions;

use App\Shared\Exceptions\BusinessException;
use Symfony\Component\HttpFoundation\Response;

/** The invitation link is unknown, expired, revoked or already used. */
final class InvitationInvalid extends BusinessException
{
    protected string $errorCode = 'invitation_invalid';

    protected int $status = Response::HTTP_GONE;

    public function __construct()
    {
        parent::__construct(__('api.members.invitation_invalid'));
    }
}
