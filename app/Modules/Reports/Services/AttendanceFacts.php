<?php

namespace App\Modules\Reports\Services;

use App\Modules\Attendance\Models\AttendanceRecord;
use App\Modules\Member\Support\MemberRoles;
use App\Modules\Organization\Models\OrganizationMember;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Flat attendance facts for reports: one object per member per session between two local dates,
 * with the member's role and team (inside the current tenant).
 *
 * Fact: user_id, name, role, team ({name, slug}|null), date, status, final, counted_lateness_seconds,
 * connected_seconds, scheduled_seconds, left_early_seconds.
 */
final class AttendanceFacts
{
    public function __construct(private readonly MemberRoles $roles) {}

    /**
     * Filters: `team` (slug), `role`, `member` (user id), `hosted_by` (user id: only students of the
     * sessions that user is part of — what a mentor may see).
     *
     * @param  array{team?: ?string, role?: ?string, member?: ?string, hosted_by?: ?string}  $filters
     * @return Collection<int, object>
     */
    public function between(string $organizationId, string $from, string $to, array $filters = []): Collection
    {
        $hostedBy = $filters['hosted_by'] ?? null;

        $rows = AttendanceRecord::query()
            ->join('scheduled_sessions', 'scheduled_sessions.id', '=', 'attendance_records.scheduled_session_id')
            ->join('users', 'users.id', '=', 'attendance_records.user_id')
            ->whereBetween('scheduled_sessions.local_date', [$from, $to])
            ->when($filters['member'] ?? null, fn ($query, $member) => $query->where('attendance_records.user_id', $member))
            ->when($hostedBy, fn ($query) => $query
                ->where('attendance_records.user_id', '!=', $hostedBy)
                ->whereIn('attendance_records.scheduled_session_id', DB::table('scheduled_session_members')->select('scheduled_session_id')->where('user_id', $hostedBy)))
            ->orderBy('users.name')
            ->orderBy('scheduled_sessions.starts_at')
            ->toBase()
            ->get([
                'attendance_records.user_id', 'users.name', 'scheduled_sessions.local_date', 'scheduled_sessions.starts_at',
                'scheduled_sessions.ends_at', 'attendance_records.status', 'attendance_records.finalized_at',
                'attendance_records.counted_lateness_seconds', 'attendance_records.connected_seconds', 'attendance_records.last_leave_at',
            ]);

        $userIds = $rows->pluck('user_id')->unique()->values()->all();
        $roles = $this->roles->forUsers($organizationId, $userIds);
        $teams = OrganizationMember::query()
            ->where('organization_id', $organizationId)
            ->whereIn('user_id', $userIds)
            ->with('team:id,name,slug')
            ->get()
            ->mapWithKeys(fn (OrganizationMember $member) => [$member->user_id => $member->team ? ['name' => $member->team->name, 'slug' => $member->team->slug] : null]);

        return $rows
            ->map(function (object $row) use ($roles, $teams): object {
                $end = CarbonImmutable::parse($row->ends_at, 'UTC')->getTimestamp();
                $lastLeave = $row->last_leave_at === null ? null : CarbonImmutable::parse($row->last_leave_at, 'UTC')->getTimestamp();

                return (object) [
                    'user_id' => $row->user_id,
                    'name' => $row->name,
                    'role' => $roles[$row->user_id] ?? null,
                    'team' => $teams[$row->user_id] ?? null,
                    'date' => substr((string) $row->local_date, 0, 10),
                    'status' => $row->status,
                    'final' => $row->finalized_at !== null,
                    'counted_lateness_seconds' => (int) $row->counted_lateness_seconds,
                    'connected_seconds' => (int) $row->connected_seconds,
                    'scheduled_seconds' => $end - CarbonImmutable::parse($row->starts_at, 'UTC')->getTimestamp(),
                    'left_early_seconds' => $lastLeave === null ? 0 : max(0, $end - $lastLeave),
                ];
            })
            ->when($hostedBy, fn (Collection $facts) => $facts->where('role', 'student'))
            ->when($filters['role'] ?? null, fn (Collection $facts, string $role) => $facts->where('role', $role))
            ->when($filters['team'] ?? null, fn (Collection $facts, string $team) => $facts->filter(fn (object $fact) => ($fact->team['slug'] ?? null) === $team))
            ->values();
    }
}
