<?php

namespace App\Modules\AccessLink\Enums;

enum GuestStatus: string
{
    /** Waiting for a host to let them in (links with host approval). */
    case Pending = 'pending';
    case Approved = 'approved';
    case Denied = 'denied';
}
