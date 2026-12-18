<?php

namespace App\Modules\Auth\Exceptions;

use App\Shared\Exceptions\BusinessException;

/**
 * Wrong phone or password, or a phone with no organization access.
 * Same message in every case so the API never reveals whether a number is registered (SRS §4.1).
 * 422 (not 401) so clients don't treat it as "session expired".
 */
final class InvalidCredentials extends BusinessException
{
    protected string $errorCode = 'invalid_credentials';

    public function __construct()
    {
        parent::__construct(__('api.auth.invalid_credentials'));
    }
}
