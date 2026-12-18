<?php

namespace App\Modules\Organization\Enums;

/** "Number of students" options on the Register your company screen. */
enum ExpectedStudents: string
{
    case UpTo20 = '1-20';
    case UpTo50 = '21-50';
    case UpTo100 = '51-100';
    case UpTo250 = '101-250';
    case UpTo500 = '251-500';
    case Over500 = '500+';
}
