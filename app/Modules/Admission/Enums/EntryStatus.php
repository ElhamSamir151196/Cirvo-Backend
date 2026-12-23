<?php

namespace App\Modules\Admission\Enums;

enum EntryStatus: string
{
    case Pending = 'pending';
    case Approved = 'approved';
    case Denied = 'denied';
}
