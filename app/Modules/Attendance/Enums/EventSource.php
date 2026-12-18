<?php

namespace App\Modules\Attendance\Enums;

enum EventSource: string
{
    case Web = 'web';
    case Mobile = 'mobile';
    /** The virtual office world server (Phase 8). */
    case World = 'world';
    case Admin = 'admin';
}
