<?php

namespace App\Modules\Contact\Enums;

/** "Team size" options on the public Contact page. */
enum TeamSize: string
{
    case UpTo15 = '1-15';
    case UpTo50 = '16-50';
    case UpTo200 = '51-200';
    case Over200 = '200+';
}
