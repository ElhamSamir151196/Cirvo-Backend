<?php

namespace App\Modules\Auth\Exceptions;

use App\Shared\Exceptions\BusinessException;
use Symfony\Component\HttpFoundation\Response;

/** The account still has the password an admin gave it. */
final class PasswordChangeRequired extends BusinessException
{
    protected string $errorCode = 'password_change_required';

    protected int $status = Response::HTTP_FORBIDDEN;

    public function __construct()
    {
        parent::__construct(__('api.auth.password_change_required'));
    }
}
