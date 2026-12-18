<?php

namespace App\Modules\Member\Exceptions;

use App\Shared\Exceptions\BusinessException;
use Symfony\Component\HttpFoundation\Response;

/** The phone already belongs to a member of this organization. */
final class AlreadyMember extends BusinessException
{
    protected string $errorCode = 'already_member';

    protected int $status = Response::HTTP_CONFLICT;

    public function __construct()
    {
        parent::__construct(__('api.members.already_member'));
    }
}
