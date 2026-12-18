<?php

namespace App\Modules\Auth\Exceptions;

use App\Shared\Exceptions\BusinessException;

/** Wrong, expired, already used or burned code. One message for all, so nothing is revealed. */
final class InvalidOtp extends BusinessException
{
    protected string $errorCode = 'invalid_otp';

    public function __construct()
    {
        parent::__construct(__('api.auth.invalid_otp'));
    }
}
