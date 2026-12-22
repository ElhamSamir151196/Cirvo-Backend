<?php

namespace App\Modules\Attendance\Services;

use App\Modules\Attendance\Enums\AttendanceStatus;
use App\Modules\Attendance\Models\AttendanceRecord;
use App\Modules\Member\Support\MemberRoles;
use App\Modules\Organization\Enums\OrganizationRole;
use App\Modules\Organization\Models\OrganizationMember;
use App\Modules\Schedule\Models\ScheduledSession;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/** Read models of the attendance screens (inside the current tenant). */
final class AttendanceQueries
{
    public function __construct(
        private readonly AttendanceService $attendance,
        private readonly MemberRoles $roles,
    ) {}

    /**
     * Every record of one local date, with member role and team; filters: team (slug), role, status.
     *
     * @param  array{team?: ?string, role?: ?string, status?: ?string}  $filters
     * @return array{records: Collection<int, AttendanceRecord>, counts: array<string, int>}
     */
    public function day(string $organizationId, string $date, array $filters): array
    {
        $this->attendance->refresh($date);

        $records = $this->recordsOn($date)->get();
        $this->decorate($organizationId, $records);

        $records = $records
            ->when($filters['team'] ?? null, fn ($items, $team) => $items->filter(fn (AttendanceRecord $record) => ($record->getAttribute('team')['slug'] ?? null) === $team))
            ->when($filters['role'] ?? null, fn ($items, $role) => $items->filter(fn (AttendanceRecord $record) => $record->getAttribute('role') === $role));

        $counts = array_fill_keys(array_map(fn (AttendanceStatus $status) => $status->value, AttendanceStatus::cases()), 0);
        foreach ($records as $record) {
            $counts[$record->status->value]++;
        }

        $records = $records->when($filters['status'] ?? null, fn ($items, $status) => $items->filter(fn (AttendanceRecord $record) => $record->status->value === $status));

        return ['records' => $records->values(), 'counts' => $counts];
    }

    /**
     * Sessions of one date the user is part of (a mentor's sessions), each with its students' records.
     *
     * @return Collection<int, array{session: ScheduledSession, records: Collection<int, AttendanceRecord>}>
     */
    public function hostedBy(string $organizationId, string $userId, string $date): \Illuminate\Support\Collection
    {
        $this->attendance->refresh($date);

        $records = $this->recordsOn($date)
            ->whereIn('scheduled_session_id', DB::table('scheduled_session_members')->select('scheduled_session_id')->where('user_id', $userId))
            ->get();
        $this->decorate($organizationId, $records);

        return $records
            ->filter(fn (AttendanceRecord $record) => $record->getAttribute('role') === OrganizationRole::Student->value)
            ->groupBy('scheduled_session_id')
            ->map(fn (Collection $items) => ['session' => $items->first()->session, 'records' => $items->values()])
            ->sortBy(fn (array $group) => $group['session']->starts_at)
            ->values();
    }

    /**
     * One member's records between two local dates (newest first), up to now.
     *
     * @return Collection<int, AttendanceRecord>
     */
    public function ofMember(string $userId, string $from, string $to): Collection
    {
        $this->attendance->refresh();

        return AttendanceRecord::query()
            ->with(['user', 'session.schedule', 'session.room'])
            ->where('user_id', $userId)
            ->whereHas('session', fn (Builder $query) => $query->whereBetween('local_date', [$from, $to])->where('starts_at', '<=', now()))
            ->get()
            ->sortByDesc(fn (AttendanceRecord $record) => $record->session->starts_at)
            ->values();
    }

    /**
     * Month summary of "My attendance": punctuality = on time ÷ final, non-excused sessions.
     *
     * @param  Collection<int, AttendanceRecord>  $records
     * @return array<string, int|float|null>
     */
    public function summary(Collection $records): array
    {
        $counted = $records->filter(fn (AttendanceRecord $record) => $record->finalized_at !== null && ! in_array($record->status, [AttendanceStatus::Excused, AttendanceStatus::Scheduled, AttendanceStatus::PendingReview], true));
        $attended = $counted->filter(fn (AttendanceRecord $record) => $record->status->attended());

        return [
            'sessions_counted' => $counted->count(),
            'sessions_attended' => $attended->count(),
            'punctuality_rate' => $counted->isEmpty() ? null : round($counted->where('status', AttendanceStatus::OnTime)->count() * 100 / $counted->count(), 1),
            'average_lateness_minutes' => $attended->isEmpty() ? null : round($attended->avg('counted_lateness_seconds') / 60, 1),
            'connected_minutes' => intdiv((int) $records->sum('connected_seconds'), 60),
        ];
    }

    /**
     * @return Builder<AttendanceRecord>
     */
    private function recordsOn(string $date): Builder
    {
        return AttendanceRecord::query()
            ->with(['session.schedule', 'session.room', 'user:id,name', 'pendingRequest.requester:id,name'])
            ->whereHas('session', fn (Builder $query) => $query->where('local_date', $date))
            ->join('scheduled_sessions', 'scheduled_sessions.id', '=', 'attendance_records.scheduled_session_id')
            ->join('users', 'users.id', '=', 'attendance_records.user_id')
            ->orderBy('scheduled_sessions.starts_at')
            ->orderBy('users.name')
            ->select('attendance_records.*');
    }

    /**
     * Adds `role` and `team` ({name, slug}) to each record.
     *
     * @param  Collection<int, AttendanceRecord>  $records
     */
    private function decorate(string $organizationId, Collection $records): void
    {
        $userIds = $records->pluck('user_id')->unique()->values()->all();
        $roles = $this->roles->forUsers($organizationId, $userIds);
        $teams = OrganizationMember::query()
            ->where('organization_id', $organizationId)
            ->whereIn('user_id', $userIds)
            ->with('team:id,name,slug')
            ->get()
            ->mapWithKeys(fn (OrganizationMember $member) => [$member->user_id => $member->team ? ['name' => $member->team->name, 'slug' => $member->team->slug] : null]);

        foreach ($records as $record) {
            $record->setAttribute('role', $roles[$record->user_id] ?? null);
            $record->setAttribute('team', $teams[$record->user_id] ?? null);
        }
    }
}
