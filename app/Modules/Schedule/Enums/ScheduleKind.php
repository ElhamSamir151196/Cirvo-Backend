<?php

namespace App\Modules\Schedule\Enums;

enum ScheduleKind: string
{
    /** Repeats every week on the chosen days. */
    case Recurring = 'recurring';

    /** A single date (also used for extra sessions). */
    case OneOff = 'one_off';
}
