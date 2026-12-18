<?php

namespace App\Modules\Schedule\Enums;

/** Approved reasons a member isn't expected (SRS §5.1: approved absences, leave). */
enum AbsenceType: string
{
    case Leave = 'leave';
    case Sick = 'sick';
    case Absence = 'absence';
}
