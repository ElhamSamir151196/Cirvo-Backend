<?php

namespace App\Modules\Member\Exceptions;

use App\Shared\Exceptions\BusinessException;
use Symfony\Component\HttpFoundation\Response;

/** Only pending invitations can be resent or revoked. */
final class InvitationNotPending extends BusinessException
{
    protected string $errorCode = 'invitation_not_pending';

    protected int $status = Response::HTTP_CONFLICT;

    public function __construct()
    {
        parent::__construct(__('api.members.invitation_not_pending'));
    }
}
