<?php

namespace App\Shared\Enums;

/** Platform-wide account status (independent of organization membership status). */
enum UserStatus: string
{
    case Active = 'active';

    case Suspended = 'suspended';
}
