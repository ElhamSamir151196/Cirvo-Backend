<?php

namespace App\Modules\Reports\Support;

use App\Modules\Reports\Enums\ReportPeriod;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Local-date windows of the reports. Weeks start on Saturday, like the schedules and the calendar.
 * Dates are "Y-m-d" strings in the organization's timezone (sessions store their local date).
 */
final class Periods
{
    public const WEEK_START = CarbonInterface::SATURDAY;

    /**
     * The window that contains $date.
     *
     * @return array{0: string, 1: string}
     */
    public static function window(ReportPeriod $period, string $date): array
    {
        $day = CarbonImmutable::createFromFormat('!Y-m-d', $date);

        return match ($period) {
            ReportPeriod::Daily => [$date, $date],
            ReportPeriod::Weekly => [$day->startOfWeek(self::WEEK_START)->toDateString(), $day->endOfWeek(self::endOfWeek())->toDateString()],
            ReportPeriod::Monthly => [$day->startOfMonth()->toDateString(), $day->endOfMonth()->toDateString()],
        };
    }

    /**
     * The chart buckets ending with the window of $date, oldest first.
     *
     * @return array<int, array{0: string, 1: string}>
     */
    public static function series(ReportPeriod $period, string $date): array
    {
        $day = CarbonImmutable::createFromFormat('!Y-m-d', $date);
        $buckets = [];

        for ($index = $period->buckets() - 1; $index >= 0; $index--) {
            $anchor = match ($period) {
                ReportPeriod::Daily => $day->subDays($index),
                ReportPeriod::Weekly => $day->subWeeks($index),
                ReportPeriod::Monthly => $day->startOfMonth()->subMonthsNoOverflow($index),
            };
            $buckets[] = self::window($period, $anchor->toDateString());
        }

        return $buckets;
    }

    /**
     * The window before the one that contains $date (what a scheduled email reports on).
     *
     * @return array{0: string, 1: string}
     */
    public static function previous(ReportPeriod $period, string $date): array
    {
        $from = self::window($period, $date)[0];

        return self::window($period, CarbonImmutable::createFromFormat('!Y-m-d', $from)->subDay()->toDateString());
    }

    private static function endOfWeek(): int
    {
        return (self::WEEK_START + 6) % 7;
    }
}
