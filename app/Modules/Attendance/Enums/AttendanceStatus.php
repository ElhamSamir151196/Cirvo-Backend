<?php

namespace App\Modules\Attendance\Enums;

/** SRS §5.3 statuses, plus `scheduled` (expected, not joined yet, not final). */
enum AttendanceStatus: string
{
    case Scheduled = 'scheduled';
    case OnTime = 'on_time';
    case Late = 'late';
    case Absent = 'absent';
    case Partial = 'partial';
    case Excused = 'excused';
    case PendingReview = 'pending_review';

    /** Statuses an admin may set by hand. */
    public static function adjustable(): array
    {
        return array_values(array_filter(self::cases(), fn (self $status) => ! in_array($status, [self::Scheduled, self::PendingReview], true)));
    }

    public function attended(): bool
    {
        return in_array($this, [self::OnTime, self::Late, self::Partial], true);
    }
}
