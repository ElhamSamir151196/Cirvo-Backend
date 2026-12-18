<?php

namespace App\Modules\Organization\Enums;

enum MemberStatus: string
{
    case Active = 'active';

    case Suspended = 'suspended';
}
