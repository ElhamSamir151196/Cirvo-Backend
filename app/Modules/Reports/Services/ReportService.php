<?php

namespace App\Modules\Reports\Services;

use App\Modules\Attendance\Services\AttendanceService;
use App\Modules\Reports\Enums\ReportPeriod;
use App\Modules\Reports\Support\Metrics;
use App\Modules\Reports\Support\Periods;
use Illuminate\Support\Collection;

/**
 * The "Reports" screen: one window (day, week or month) with totals and a row per member, plus the
 * chart buckets leading up to it (scheduled vs connected hours, punctuality trend).
 */
final class ReportService
{
    /** Columns of the CSV export, in order. */
    public const CSV_COLUMNS = ['member', 'role', 'team', 'from', 'to', 'sessions_attended', 'sessions_counted', 'attendance_rate', 'punctuality_rate', 'average_lateness_min', 'connected_min', 'scheduled_min', 'left_early', 'absent', 'excused'];

    public function __construct(
        private readonly AttendanceFacts $facts,
        private readonly AttendanceService $attendance,
    ) {}

    /**
     * @param  array{team?: ?string, role?: ?string, member?: ?string, hosted_by?: ?string}  $filters
     * @return array<string, mixed>
     */
    public function attendance(string $organizationId, ReportPeriod $period, string $date, array $filters = []): array
    {
        $this->attendance->refresh();

        [$from, $to] = Periods::window($period, $date);
        $series = Periods::series($period, $date);
        $facts = $this->facts->between($organizationId, $series[0][0], $to, $filters);
        $inWindow = $facts->filter(fn (object $fact) => $fact->date >= $from && $fact->date <= $to);

        return [
            'period' => $period->value,
            'from' => $from,
            'to' => $to,
            'totals' => Metrics::of($inWindow),
            'members' => $this->byMember($inWindow),
            'series' => array_map(function (array $bucket) use ($facts): array {
                $metrics = Metrics::of($facts->filter(fn (object $fact) => $fact->date >= $bucket[0] && $fact->date <= $bucket[1]));

                return [
                    'from' => $bucket[0],
                    'to' => $bucket[1],
                    'scheduled_minutes' => $metrics['scheduled_minutes'],
                    'connected_minutes' => $metrics['connected_minutes'],
                    'punctuality_rate' => $metrics['punctuality_rate'],
                ];
            }, $series),
        ];
    }

    /**
     * CSV of a report: one line per member.
     *
     * @param  array<string, mixed>  $report
     */
    public function csv(array $report): string
    {
        $out = fopen('php://temp', 'r+');
        fputcsv($out, self::CSV_COLUMNS, escape: '');

        foreach ($report['members'] as $row) {
            fputcsv($out, array_map(self::safe(...), [
                $row['member']['name'], $row['member']['role'] ?? '', $row['member']['team']['name'] ?? '',
                $report['from'], $report['to'], $row['sessions_attended'], $row['sessions_counted'],
                $row['attendance_rate'] ?? '', $row['punctuality_rate'] ?? '', $row['average_lateness_minutes'] ?? '',
                $row['connected_minutes'], $row['scheduled_minutes'], $row['left_early'], $row['absent'], $row['excused'],
            ]), escape: '');
        }

        rewind($out);
        $csv = (string) stream_get_contents($out);
        fclose($out);

        return $csv;
    }

    /**
     * @param  Collection<int, object>  $facts
     * @return array<int, array<string, mixed>>
     */
    private function byMember(Collection $facts): array
    {
        return $facts
            ->groupBy('user_id')
            ->map(fn (Collection $items) => [
                'member' => ['id' => $items->first()->user_id, 'name' => $items->first()->name, 'role' => $items->first()->role, 'team' => $items->first()->team],
                ...Metrics::of($items),
            ])
            ->sortBy(fn (array $row) => mb_strtolower($row['member']['name']))
            ->values()
            ->all();
    }

    /** Values a spreadsheet would run as a formula are prefixed with a quote (CSV injection). */
    private static function safe(mixed $value): mixed
    {
        return is_string($value) && preg_match('/^[=+\-@\t\r]/', $value) === 1 ? "'".$value : $value;
    }
}
