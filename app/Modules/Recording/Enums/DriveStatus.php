<?php

namespace App\Modules\Recording\Enums;

enum DriveStatus: string
{
    case Connected = 'connected';
    /** Google no longer accepts our access: connect again. */
    case Expired = 'expired';
    case Error = 'error';
}
