<?php

namespace App\Modules\Contact\Enums;

enum ContactMessageStatus: string
{
    case New = 'new';
    case Handled = 'handled';
}
