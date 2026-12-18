<?php

namespace App\Modules\Auth\Exceptions;

use App\Shared\Exceptions\BusinessException;
use Symfony\Component\HttpFoundation\Response;

final class AccountSuspended extends BusinessException
{
    protected string $errorCode = 'account_suspended';

    protected int $status = Response::HTTP_FORBIDDEN;

    public function __construct()
    {
        parent::__construct(__('api.auth.account_suspended'));
    }
}
