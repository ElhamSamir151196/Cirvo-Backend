<?php

namespace App\Modules\Reports\Enums;

/** Report granularity: the window shown in the table and the size of each chart bucket. */
enum ReportPeriod: string
{
    case Daily = 'daily';
    case Weekly = 'weekly';
    case Monthly = 'monthly';

    /** How many buckets the charts show (the last one is the current window). */
    public function buckets(): int
    {
        return match ($this) {
            self::Daily => 14,
            self::Weekly => 8,
            self::Monthly => 6,
        };
    }
}
