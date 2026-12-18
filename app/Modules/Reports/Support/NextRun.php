<?php

namespace App\Modules\Reports\Support;

use App\Modules\Reports\Enums\ReportPeriod;
use Carbon\CarbonImmutable;

/**
 * When a scheduled email goes out: 07:00 in the organization's timezone, the day after a day ends,
 * on the first day of the week (Saturday) or on the first day of the month.
 */
final class NextRun
{
    public const HOUR = 7;

    public static function after(ReportPeriod $period, CarbonImmutable $moment, string $timezone): CarbonImmutable
    {
        $local = $moment->setTimezone($timezone);
        $candidate = match ($period) {
            ReportPeriod::Daily => $local->setTime(self::HOUR, 0),
            ReportPeriod::Weekly => $local->startOfWeek(Periods::WEEK_START)->setTime(self::HOUR, 0),
            ReportPeriod::Monthly => $local->startOfMonth()->setTime(self::HOUR, 0),
        };

        while ($candidate->lessThanOrEqualTo($local)) {
            $candidate = match ($period) {
                ReportPeriod::Daily => $candidate->addDay(),
                ReportPeriod::Weekly => $candidate->addWeek(),
                ReportPeriod::Monthly => $candidate->addMonthNoOverflow(),
            };
        }

        return $candidate->utc();
    }
}
