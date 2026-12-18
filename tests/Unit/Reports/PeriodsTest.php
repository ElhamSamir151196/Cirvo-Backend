<?php

use App\Modules\Reports\Enums\ReportPeriod;
use App\Modules\Reports\Support\NextRun;
use App\Modules\Reports\Support\Periods;
use Carbon\CarbonImmutable;

it('builds day, week (Saturday to Friday) and month windows', function () {
    // Tuesday 23 March 2027.
    expect(Periods::window(ReportPeriod::Daily, '2027-03-23'))->toBe(['2027-03-23', '2027-03-23'])
        ->and(Periods::window(ReportPeriod::Weekly, '2027-03-23'))->toBe(['2027-03-20', '2027-03-26'])
        ->and(Periods::window(ReportPeriod::Weekly, '2027-03-20'))->toBe(['2027-03-20', '2027-03-26'])
        ->and(Periods::window(ReportPeriod::Weekly, '2027-03-26'))->toBe(['2027-03-20', '2027-03-26'])
        ->and(Periods::window(ReportPeriod::Monthly, '2027-02-10'))->toBe(['2027-02-01', '2027-02-28']);
});

it('lists the chart buckets ending with the current window', function () {
    $weeks = Periods::series(ReportPeriod::Weekly, '2027-03-23');
    $months = Periods::series(ReportPeriod::Monthly, '2027-03-31');

    expect(Periods::series(ReportPeriod::Daily, '2027-03-23'))->toHaveCount(14)
        ->and($weeks)->toHaveCount(8)
        ->and($weeks[0])->toBe(['2027-01-30', '2027-02-05'])
        ->and(end($weeks))->toBe(['2027-03-20', '2027-03-26'])
        ->and($months)->toHaveCount(6)
        ->and($months[0])->toBe(['2026-10-01', '2026-10-31'])
        ->and(end($months))->toBe(['2027-03-01', '2027-03-31']);
});

it('reports on the previous window and sends at 07:00 local time', function () {
    expect(Periods::previous(ReportPeriod::Weekly, '2027-03-23'))->toBe(['2027-03-13', '2027-03-19'])
        ->and(Periods::previous(ReportPeriod::Monthly, '2027-03-01'))->toBe(['2027-02-01', '2027-02-28']);

    $now = CarbonImmutable::parse('2027-03-23 08:00:00', 'UTC'); // 10:00 in Cairo
    expect(NextRun::after(ReportPeriod::Daily, $now, 'Africa/Cairo')->toIso8601ZuluString())->toBe('2027-03-24T05:00:00Z')
        ->and(NextRun::after(ReportPeriod::Weekly, $now, 'Africa/Cairo')->toIso8601ZuluString())->toBe('2027-03-27T05:00:00Z')
        ->and(NextRun::after(ReportPeriod::Monthly, $now, 'Africa/Cairo')->toIso8601ZuluString())->toBe('2027-04-01T05:00:00Z')
        // Before 07:00 the same day's run is still ahead.
        ->and(NextRun::after(ReportPeriod::Daily, CarbonImmutable::parse('2027-03-23 03:00:00', 'UTC'), 'Africa/Cairo')->toIso8601ZuluString())->toBe('2027-03-23T05:00:00Z');
});
