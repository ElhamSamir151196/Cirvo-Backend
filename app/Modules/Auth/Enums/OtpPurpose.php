<?php

namespace App\Modules\Auth\Enums;

enum OtpPurpose: string
{
    case PasswordReset = 'password_reset';
}
