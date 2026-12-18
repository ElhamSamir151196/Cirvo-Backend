<?php

namespace App\Modules\Reports\Support;

use Illuminate\Support\Collection;

/**
 * Attendance numbers of a set of facts (see AttendanceFacts). Only FINAL records count: a session is
 * part of the reports once it and its verification window have ended.
 *
 *  - attendance_rate  = attended (on time, late, partial) ÷ counted (attended + absent)
 *  - punctuality_rate = on time ÷ counted
 *  - average lateness = mean counted lateness of attended sessions
 *  - scheduled vs connected minutes exclude excused sessions
 *  - left early       = attended sessions whose last presence ended LEFT_EARLY_MINUTES or more before the end
 *
 * Excused and pending-review records are reported but don't count for or against the rates.
 */
final class Metrics
{
    public const LEFT_EARLY_MINUTES = 10;

    /**
     * @param  Collection<int, object>  $facts
     * @return array<string, int|float|null>
     */
    public static function of(Collection $facts): array
    {
        $final = $facts->filter(fn (object $fact) => $fact->final);
        $counted = $final->filter(fn (object $fact) => in_array($fact->status, ['on_time', 'late', 'partial', 'absent'], true));
        $attended = $counted->filter(fn (object $fact) => $fact->status !== 'absent');
        $notExcused = $final->filter(fn (object $fact) => $fact->status !== 'excused');

        return [
            'sessions_scheduled' => $final->count(),
            'sessions_counted' => $counted->count(),
            'sessions_attended' => $attended->count(),
            'on_time' => $counted->where('status', 'on_time')->count(),
            'late' => $counted->where('status', 'late')->count(),
            'partial' => $counted->where('status', 'partial')->count(),
            'absent' => $counted->where('status', 'absent')->count(),
            'excused' => $final->where('status', 'excused')->count(),
            'pending_review' => $final->where('status', 'pending_review')->count(),
            'attendance_rate' => self::rate($attended->count(), $counted->count()),
            'punctuality_rate' => self::rate($counted->where('status', 'on_time')->count(), $counted->count()),
            'average_lateness_minutes' => $attended->isEmpty() ? null : round($attended->avg('counted_lateness_seconds') / 60, 1),
            'scheduled_minutes' => intdiv((int) $notExcused->sum('scheduled_seconds'), 60),
            'connected_minutes' => intdiv((int) $notExcused->sum('connected_seconds'), 60),
            'left_early' => $attended->filter(fn (object $fact) => $fact->left_early_seconds >= self::LEFT_EARLY_MINUTES * 60)->count(),
        ];
    }

    private static function rate(int $part, int $whole): ?float
    {
        return $whole === 0 ? null : round($part * 100 / $whole, 1);
    }
}
