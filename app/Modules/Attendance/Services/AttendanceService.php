<?php

namespace App\Modules\Attendance\Services;

use App\Modules\Attendance\DTOs\AttendanceResult;
use App\Modules\Attendance\DTOs\PresencePolicy;
use App\Modules\Attendance\DTOs\SessionWindow;
use App\Modules\Attendance\Enums\AttendanceStatus;
use App\Modules\Attendance\Enums\CorrectionStatus;
use App\Modules\Attendance\Enums\PresenceEventType;
use App\Modules\Attendance\Models\AttendanceEvent;
use App\Modules\Attendance\Models\AttendanceRecord;
use App\Modules\Attendance\Models\CorrectionRequest;
use App\Modules\Organization\DTOs\OrganizationSettings;
use App\Modules\Organization\Models\Organization;
use App\Modules\Schedule\Enums\SessionStatus;
use App\Modules\Schedule\Models\ScheduledSession;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Turns presence events into stored attendance records (inside the current tenant).
 *
 *  - Records exist for every expected member of a session that isn't cancelled.
 *  - Recalculation is idempotent and stops once a record is finalized (after the verification window);
 *    `force` recalculates a finalized record, e.g. after a correction.
 *  - Overrides (manual corrections) always win; a pending correction request or repeated disconnects
 *    put a finalized record in `pending_review`.
 */
final class AttendanceService
{
    public function __construct(private readonly AttendanceCalculator $calculator) {}

    public function policy(string $organizationId): PresencePolicy
    {
        $settings = OrganizationSettings::fromOrganization(Organization::query()->findOrFail($organizationId))->attendance;

        return new PresencePolicy((int) $settings['heartbeat_interval_seconds'], (bool) $settings['track_idle_time'], (bool) $settings['allow_breaks']);
    }

    /**
     * Recalculate one session for all (or some) of its expected members.
     *
     * @param  ?array<int, string>  $userIds
     */
    public function recalculate(ScheduledSession $session, ?array $userIds = null, bool $force = false): void
    {
        if ($session->status === SessionStatus::Cancelled) {
            // A cancelled session expects nobody; corrected records stay for the audit trail.
            AttendanceRecord::query()->where('scheduled_session_id', $session->id)->whereNull('overrides')->delete();

            return;
        }

        $now = CarbonImmutable::now()->getTimestamp();
        $policy = $this->policy($session->organization_id);

        $members = DB::table('scheduled_session_members')
            ->where('scheduled_session_id', $session->id)
            ->when($userIds !== null, fn ($query) => $query->whereIn('user_id', $userIds))
            ->pluck('absence_id', 'user_id');

        if ($members->isEmpty()) {
            return;
        }

        $existing = AttendanceRecord::query()->where('scheduled_session_id', $session->id)->whereIn('user_id', $members->keys())->get()->keyBy('user_id');
        $pending = CorrectionRequest::query()
            ->whereIn('attendance_record_id', $existing->pluck('id'))
            ->where('status', CorrectionStatus::Pending)
            ->pluck('attendance_record_id')
            ->flip();

        $events = $this->events($session, $members->keys()->all(), $policy, $now);

        foreach ($members as $userId => $absenceId) {
            /** @var ?AttendanceRecord $record */
            $record = $existing->get($userId);
            if ($record?->finalized_at !== null && ! $force) {
                continue;
            }

            $window = $this->window($session, $absenceId !== null);
            $result = $this->calculator->calculate($events->get($userId, []), $window, $policy, $now);

            if ($record !== null) {
                $this->store($record, $result, $window, $pending->has($record->id));

                continue;
            }

            try {
                // The transaction (a savepoint inside another one) keeps the connection usable when the insert fails.
                DB::transaction(fn () => $this->store(new AttendanceRecord(['scheduled_session_id' => $session->id, 'user_id' => $userId]), $result, $window, false));
            } catch (UniqueConstraintViolationException) {
                // Another request created it since we looked: go on with that one.
                $record = AttendanceRecord::query()->where('scheduled_session_id', $session->id)->where('user_id', $userId)->first();
                if ($record !== null && ($record->finalized_at === null || $force)) {
                    $this->store($record, $result, $window, false);
                }
            }
        }
    }

    /** Recalculate one record (after a correction or a request), even if final. */
    public function recalculateRecord(AttendanceRecord $record): AttendanceRecord
    {
        $this->recalculate($record->session()->firstOrFail(), [$record->user_id], force: true);

        return $record->refresh();
    }

    /**
     * Sessions that may still change: started (or about to) and not finalized for everyone.
     * Used by the 5-minute command and before showing a day.
     *
     * @return Builder<ScheduledSession>
     */
    public function openSessions(?string $date = null): Builder
    {
        $now = CarbonImmutable::now();

        return ScheduledSession::query()
            ->where('status', SessionStatus::Scheduled)
            ->where('starts_at', '<=', $now->addSeconds(PresencePolicy::EARLY_JOIN_SECONDS))
            ->when($date !== null, fn (Builder $query) => $query->where('local_date', $date), fn (Builder $query) => $query->where('ends_at', '>=', $now->subDays(7)))
            ->where(fn (Builder $query) => $query
                ->whereNotExists(fn ($sub) => $sub->select(DB::raw(1))->from('attendance_records')->whereColumn('attendance_records.scheduled_session_id', 'scheduled_sessions.id'))
                ->orWhereExists(fn ($sub) => $sub->select(DB::raw(1))->from('attendance_records')->whereColumn('attendance_records.scheduled_session_id', 'scheduled_sessions.id')->whereNull('finalized_at')));
    }

    /** Bring every open session of the current tenant (or of one local date) up to date. */
    public function refresh(?string $date = null): void
    {
        $this->openSessions($date)->each(fn (ScheduledSession $session) => $this->recalculate($session));
    }

    /** A member's sessions running around now (called when they join / leave / take a break). */
    public function refreshUserNow(string $userId): void
    {
        $now = CarbonImmutable::now();

        ScheduledSession::query()
            ->where('status', SessionStatus::Scheduled)
            ->where('starts_at', '<=', $now->addSeconds(PresencePolicy::EARLY_JOIN_SECONDS))
            ->where('ends_at', '>=', $now->subSeconds(PresencePolicy::VERIFICATION_SECONDS))
            ->whereHas('members', fn (Builder $query) => $query->where('users.id', $userId))
            ->each(fn (ScheduledSession $session) => $this->recalculate($session, [$userId]));
    }

    /**
     * Members connected right now (current tenant): a connection is live while its last signal is
     * within the heartbeat tolerance and wasn't `left`.
     *
     * @return array<int, string> user ids
     */
    public function onlineUserIds(string $organizationId): array
    {
        $since = CarbonImmutable::now()->subSeconds($this->policy($organizationId)->tolerance());

        return AttendanceEvent::query()
            ->where('occurred_at', '>=', $since)
            ->where('type', '!=', 'manual_adjustment')
            ->orderBy('occurred_at')
            ->get(['user_id', 'connection_id', 'type'])
            ->groupBy(fn (AttendanceEvent $event) => $event->user_id.'|'.$event->connection_id)
            ->filter(fn (Collection $events) => $events->last()->type !== PresenceEventType::Left)
            ->map(fn (Collection $events) => $events->last()->user_id)
            ->unique()
            ->values()
            ->all();
    }

    private function window(ScheduledSession $session, bool $excused): SessionWindow
    {
        return new SessionWindow(
            start: $session->starts_at->getTimestamp(),
            end: $session->ends_at->getTimestamp(),
            graceSeconds: (int) $session->policy['grace_minutes'] * 60,
            minimumPercent: (int) $session->policy['minimum_attendance_percent'],
            allowedBreakSeconds: (int) ($session->policy['break_minutes'] ?? 0) * 60,
            excused: $excused,
        );
    }

    /**
     * Events of the members around the session, grouped by user, in calculator form.
     *
     * @param  array<int, string>  $userIds
     * @return Collection<string, array<int, array{connection: string, type: PresenceEventType, at: int}>>
     */
    private function events(ScheduledSession $session, array $userIds, PresencePolicy $policy, int $now): Collection
    {
        $from = $session->starts_at->copy()->subSeconds(PresencePolicy::EARLY_JOIN_SECONDS + $policy->tolerance());
        $to = Carbon::createFromTimestamp(min($session->ends_at->getTimestamp(), $now))->addSeconds($policy->tolerance());

        return AttendanceEvent::query()
            ->whereIn('user_id', $userIds)
            ->whereBetween('occurred_at', [$from, $to])
            ->orderBy('occurred_at')
            ->get(['user_id', 'connection_id', 'type', 'occurred_at'])
            ->groupBy('user_id')
            ->map(fn (Collection $events) => $events->map(fn (AttendanceEvent $event) => [
                'connection' => $event->connection_id,
                'type' => $event->type,
                'at' => $event->occurred_at->getTimestamp(),
            ])->all());
    }

    private function store(AttendanceRecord $record, AttendanceResult $result, SessionWindow $window, bool $pendingRequest): void
    {
        $overrides = $record->overrides ?? [];

        $firstJoin = array_key_exists('first_join_at', $overrides) ? $overrides['first_join_at'] : $result->firstJoin;
        $raw = $firstJoin === null ? 0 : max(0, $firstJoin - $window->start);
        $counted = max(0, $raw - $window->graceSeconds);
        $status = $result->status;

        if (array_key_exists('first_join_at', $overrides) && ! in_array($status, [AttendanceStatus::Excused, AttendanceStatus::Partial], true)) {
            $status = $firstJoin === null ? ($result->finalized ? AttendanceStatus::Absent : AttendanceStatus::Scheduled) : ($counted > 0 ? AttendanceStatus::Late : AttendanceStatus::OnTime);
        }
        $connected = (int) ($overrides['connected_seconds'] ?? $result->connected);
        if (array_key_exists('connected_seconds', $overrides) && $result->finalized && $firstJoin !== null && in_array($status, [AttendanceStatus::OnTime, AttendanceStatus::Late, AttendanceStatus::Partial], true)) {
            $credited = $connected + min($result->breaks, $window->allowedBreakSeconds);
            $status = $credited * 100 < $window->minimumPercent * $window->duration()
                ? AttendanceStatus::Partial
                : ($counted > 0 ? AttendanceStatus::Late : AttendanceStatus::OnTime);
        }
        if (isset($overrides['status'])) {
            $status = AttendanceStatus::from($overrides['status']);
        }

        $reviewReason = match (true) {
            $pendingRequest => 'correction_requested',
            $result->finalized && $result->disconnects >= PresencePolicy::REVIEW_DISCONNECTS && ! isset($overrides['status']) => 'repeated_disconnects',
            default => null,
        };

        $record->fill([
            'first_join_at' => $firstJoin === null ? null : Carbon::createFromTimestamp($firstJoin),
            'last_leave_at' => $result->lastLeave === null ? null : Carbon::createFromTimestamp($result->lastLeave),
            'raw_lateness_seconds' => $raw,
            'counted_lateness_seconds' => $counted,
            'connected_seconds' => $connected,
            'break_seconds' => $result->breaks,
            'idle_seconds' => $result->idle,
            'disconnects' => $result->disconnects,
            'status' => $reviewReason !== null ? AttendanceStatus::PendingReview : $status,
            'review_reason' => $reviewReason,
            'calculated_at' => now(),
            'finalized_at' => $result->finalized ? ($record->finalized_at ?? now()) : null,
        ])->save();
    }
}
