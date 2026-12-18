<?php

namespace App\Modules\Attendance\Services;

use App\Modules\Attendance\DTOs\AttendanceResult;
use App\Modules\Attendance\DTOs\PresencePolicy;
use App\Modules\Attendance\DTOs\SessionWindow;
use App\Modules\Attendance\Enums\AttendanceStatus;
use App\Modules\Attendance\Enums\PresenceEventType;

/**
 * Pure attendance math (no database): presence events of ONE member → attendance at one session.
 * Same input, same output, so recalculating is always safe (idempotent).
 *
 * 1. Per connection (tab / device), signals no more than `tolerance` apart form one connected interval;
 *    a longer gap is a disconnect. Intervals end at the last signal (confirmed time only).
 * 2. Intervals of all connections are merged, so two tabs never count twice (SRS §5.4).
 * 3. Within the session: first join, lateness, connected / break / idle time and disconnects.
 *    Raw lateness = max(0, first join − start); counted = max(0, raw − grace) (SRS §5.3).
 * 4. Status: excused › absent (only after the verification window) › partial (credited time under the
 *    minimum %, once final) › late › on time. Before the window ends a member who hasn't joined is `scheduled`.
 */
final class AttendanceCalculator
{
    /**
     * @param  array<int, array{connection: string, type: PresenceEventType, at: int}>  $events  sorted by time
     */
    public function calculate(array $events, SessionWindow $session, PresencePolicy $policy, int $now): AttendanceResult
    {
        $windowEnd = min($session->end, $now);
        $connected = $this->merge($this->connectionIntervals($events, $policy));

        $inSession = $this->clip($connected, $session->start, $windowEnd);
        $breaks = $policy->allowBreaks ? $this->clip($this->spans($events, PresenceEventType::BreakStarted, PresenceEventType::BreakEnded, $windowEnd), $session->start, $windowEnd) : [];
        $idle = $policy->trackIdle ? $this->clip($this->spans($events, PresenceEventType::IdleStarted, PresenceEventType::IdleEnded, $windowEnd), $session->start, $windowEnd) : [];

        $breakSeconds = $this->length($this->intersect($inSession, $breaks));
        $connectedSeconds = $this->length($inSession) - $breakSeconds;
        $idleSeconds = $this->length($this->intersect($inSession, $idle));

        $firstJoin = $this->firstJoin($connected, $session);
        $lastLeave = $inSession === [] ? null : end($inSession)[1];
        $rawLateness = $firstJoin === null ? 0 : max(0, $firstJoin - $session->start);
        $countedLateness = max(0, $rawLateness - $session->graceSeconds);
        $finalized = $now >= $session->end + PresencePolicy::VERIFICATION_SECONDS;

        return new AttendanceResult(
            firstJoin: $firstJoin,
            lastLeave: $lastLeave,
            rawLateness: $rawLateness,
            countedLateness: $countedLateness,
            connected: $connectedSeconds,
            breaks: $breakSeconds,
            idle: $idleSeconds,
            disconnects: max(0, count($inSession) - 1),
            status: $this->status($session, $firstJoin, $connectedSeconds, $breakSeconds, $countedLateness, $finalized),
            finalized: $finalized,
        );
    }

    private function status(SessionWindow $session, ?int $firstJoin, int $connected, int $breaks, int $countedLateness, bool $finalized): AttendanceStatus
    {
        if ($session->excused) {
            return AttendanceStatus::Excused;
        }

        if ($firstJoin === null) {
            return $finalized ? AttendanceStatus::Absent : AttendanceStatus::Scheduled;
        }

        $credited = $connected + min($breaks, $session->allowedBreakSeconds);
        if ($finalized && $credited * 100 < $session->minimumPercent * $session->duration()) {
            return AttendanceStatus::Partial;
        }

        return $countedLateness > 0 ? AttendanceStatus::Late : AttendanceStatus::OnTime;
    }

    /**
     * The start of the first connected stretch that is still there at the start (or begins during the
     * session). Joining an hour early counts; dropping in and leaving before the start doesn't.
     *
     * @param  array<int, array{0: int, 1: int}>  $connected
     */
    private function firstJoin(array $connected, SessionWindow $session): ?int
    {
        foreach ($connected as [$start, $end]) {
            if ($end < $session->start || $start > $session->end) {
                continue;
            }
            if ($start >= $session->start - PresencePolicy::EARLY_JOIN_SECONDS) {
                return $start;
            }

            // Connected since before the early window: count from the window's start.
            return $session->start - PresencePolicy::EARLY_JOIN_SECONDS;
        }

        return null;
    }

    /**
     * @param  array<int, array{connection: string, type: PresenceEventType, at: int}>  $events
     * @return array<int, array{0: int, 1: int}>
     */
    private function connectionIntervals(array $events, PresencePolicy $policy): array
    {
        $intervals = [];
        /** @var array<string, array{0: int, 1: int}> $open */
        $open = [];

        foreach ($events as $event) {
            if (! $event['type']->isSignal()) {
                continue;
            }

            $id = $event['connection'];
            $at = $event['at'];

            if (isset($open[$id]) && $at - $open[$id][1] > $policy->tolerance()) {
                $intervals[] = $open[$id]; // silent gap: the connection dropped at its last signal
                unset($open[$id]);
            }

            if (isset($open[$id])) {
                $open[$id][1] = $at;
            } elseif ($event['type'] !== PresenceEventType::Left) {
                $open[$id] = [$at, $at];
            }

            if ($event['type'] === PresenceEventType::Left && isset($open[$id])) {
                $intervals[] = $open[$id];
                unset($open[$id]);
            }
        }

        return [...$intervals, ...array_values($open)];
    }

    /**
     * Start/end pairs of one member (breaks, idle); an open span runs until $until.
     *
     * @param  array<int, array{connection: string, type: PresenceEventType, at: int}>  $events
     * @return array<int, array{0: int, 1: int}>
     */
    private function spans(array $events, PresenceEventType $startType, PresenceEventType $endType, int $until): array
    {
        $spans = [];
        $openedAt = null;

        foreach ($events as $event) {
            if ($event['type'] === $startType && $openedAt === null) {
                $openedAt = $event['at'];
            } elseif (($event['type'] === $endType || $event['type'] === PresenceEventType::Left) && $openedAt !== null) {
                $spans[] = [$openedAt, $event['at']];
                $openedAt = null;
            }
        }

        if ($openedAt !== null && $openedAt < $until) {
            $spans[] = [$openedAt, $until];
        }

        return $this->merge($spans);
    }

    /**
     * @param  array<int, array{0: int, 1: int}>  $intervals
     * @return array<int, array{0: int, 1: int}>
     */
    private function merge(array $intervals): array
    {
        usort($intervals, fn (array $a, array $b) => $a[0] <=> $b[0]);
        $merged = [];

        foreach ($intervals as [$start, $end]) {
            $last = array_key_last($merged);
            if ($last !== null && $start <= $merged[$last][1]) {
                $merged[$last][1] = max($merged[$last][1], $end);
            } else {
                $merged[] = [$start, $end];
            }
        }

        return $merged;
    }

    /**
     * @param  array<int, array{0: int, 1: int}>  $intervals
     * @return array<int, array{0: int, 1: int}>
     */
    private function clip(array $intervals, int $from, int $to): array
    {
        $clipped = [];
        foreach ($intervals as [$start, $end]) {
            if ($end < $from || $start > $to) {
                continue;
            }
            $clipped[] = [max($start, $from), min($end, $to)];
        }

        return $clipped;
    }

    /**
     * @param  array<int, array{0: int, 1: int}>  $a
     * @param  array<int, array{0: int, 1: int}>  $b
     * @return array<int, array{0: int, 1: int}>
     */
    private function intersect(array $a, array $b): array
    {
        $result = [];
        foreach ($a as [$aStart, $aEnd]) {
            foreach ($b as [$bStart, $bEnd]) {
                $start = max($aStart, $bStart);
                $end = min($aEnd, $bEnd);
                if ($start < $end) {
                    $result[] = [$start, $end];
                }
            }
        }

        return $result;
    }

    /**
     * @param  array<int, array{0: int, 1: int}>  $intervals
     */
    private function length(array $intervals): int
    {
        return array_sum(array_map(fn (array $interval) => $interval[1] - $interval[0], $intervals));
    }
}
