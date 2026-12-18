<?php

namespace App\Modules\Reports\Services;

use App\Models\User;
use App\Modules\Attendance\Enums\AttendanceStatus;
use App\Modules\Attendance\Enums\CorrectionStatus;
use App\Modules\Attendance\Http\Resources\AttendanceRecordResource;
use App\Modules\Attendance\Models\AttendanceRecord;
use App\Modules\Attendance\Models\CorrectionRequest;
use App\Modules\Attendance\Services\AttendanceQueries;
use App\Modules\Attendance\Services\AttendanceService;
use App\Modules\Member\Support\MemberRoles;
use App\Modules\Organization\DTOs\OrganizationSettings;
use App\Modules\Organization\Enums\MemberStatus;
use App\Modules\Organization\Enums\OrganizationRole;
use App\Modules\Organization\Models\Organization;
use App\Modules\Organization\Models\OrganizationMember;
use App\Modules\Reports\Enums\ReportPeriod;
use App\Modules\Reports\Support\Metrics;
use App\Modules\Reports\Support\Periods;
use App\Modules\Schedule\Enums\SessionStatus;
use App\Modules\Schedule\Http\Resources\ScheduledSessionResource;
use App\Modules\Schedule\Models\ScheduledSession;
use App\Modules\Schedule\Services\Calendar;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/** The home screens: the admin overview and a member's "My day" (with their students for mentors). */
final class DashboardService
{
    /** Students late this many times in a week need a follow-up. */
    public const REPEATED_LATENESS = 2;

    public function __construct(
        private readonly AttendanceQueries $queries,
        private readonly AttendanceService $attendance,
        private readonly AttendanceFacts $facts,
        private readonly Calendar $calendar,
        private readonly MemberRoles $roles,
    ) {}

    /**
     * Admin overview of one local date, optionally for one team (slug). Phone numbers of late and
     * absent members are included only for those allowed to see members.
     *
     * @return array<string, mixed>
     */
    public function overview(Organization $organization, string $date, ?string $team, bool $withPhones, Request $request): array
    {
        $day = $this->queries->day($organization->id, $date, ['team' => $team]);
        $previousDate = CarbonImmutable::createFromFormat('!Y-m-d', $date)->subDay()->toDateString();
        $previous = $this->queries->day($organization->id, $previousDate, ['team' => $team])['counts'];

        /** @var Collection<int, AttendanceRecord> $records */
        $records = $day['records'];
        $expected = $records->reject(fn (AttendanceRecord $record) => $record->status === AttendanceStatus::Excused)->pluck('user_id')->unique();
        $isToday = $date === CarbonImmutable::now($organization->timezone)->toDateString();
        $online = $this->attendance->onlineUserIds($organization->id);
        $phones = $withPhones ? User::query()->whereIn('id', $records->pluck('user_id'))->pluck('phone', 'id') : collect();

        $contact = fn (AttendanceRecord $record) => [
            'record_id' => $record->id,
            'member' => ['id' => $record->user_id, 'name' => $record->user->name, 'phone' => $phones[$record->user_id] ?? null],
            'session' => $record->session->title,
            'counted_lateness_minutes' => (int) ceil($record->counted_lateness_seconds / 60),
        ];

        [$weekFrom, $weekTo] = Periods::window(ReportPeriod::Weekly, $date);
        $from14 = CarbonImmutable::createFromFormat('!Y-m-d', $date)->subDays(13)->toDateString();
        $recent = $this->facts->between($organization->id, $from14, $date, ['team' => $team]);
        $week = $this->facts->between($organization->id, $weekFrom, $weekTo);

        return [
            'date' => $date,
            'expected' => $expected->count(),
            'present' => $records->filter(fn (AttendanceRecord $record) => $record->first_join_at !== null)->pluck('user_id')->unique()->count(),
            'present_now' => $isToday ? $expected->intersect($online)->count() : null,
            'counts' => $day['counts'],
            'previous_counts' => $previous,
            'late' => $records->where('status', AttendanceStatus::Late)->map($contact)->values(),
            'absent' => $records->where('status', AttendanceStatus::Absent)->map($contact)->values(),
            'needs_review' => AttendanceRecordResource::collection(
                $records->filter(fn (AttendanceRecord $record) => in_array($record->status, [AttendanceStatus::PendingReview, AttendanceStatus::Partial, AttendanceStatus::Absent], true) || $record->pendingRequest !== null)->values(),
            )->resolve($request),
            'punctuality' => collect(range(13, 0))->map(function (int $daysAgo) use ($date, $recent): array {
                $day = CarbonImmutable::createFromFormat('!Y-m-d', $date)->subDays($daysAgo)->toDateString();
                $facts = $recent->where('date', $day);

                return [
                    'date' => $day,
                    'on_time' => $facts->where('status', 'on_time')->count(),
                    'late' => $facts->where('status', 'late')->count(),
                    'absent' => $facts->where('status', 'absent')->count(),
                ];
            })->values(),
            'live' => $this->members($organization->id, $online),
            'teams' => $week->groupBy(fn (object $fact) => $fact->team['slug'] ?? '')
                ->reject(fn (Collection $facts, string $slug) => $slug === '')
                ->map(fn (Collection $facts) => ['team' => $facts->first()->team, ...array_intersect_key(Metrics::of($facts), array_flip(['punctuality_rate', 'attendance_rate', 'connected_minutes', 'scheduled_minutes']))])
                ->sortBy(fn (array $row) => $row['team']['name'])
                ->values(),
            'week' => ['from' => $weekFrom, 'to' => $weekTo],
        ];
    }

    /**
     * "My day" of the signed-in member: next session, today's sessions and their month; mentors also get
     * their students (present now, late today, who needs a follow-up).
     *
     * @return array<string, mixed>
     */
    public function personal(Organization $organization, User $user, bool $withStudents, Request $request): array
    {
        $now = CarbonImmutable::now();
        $today = $now->setTimezone($organization->timezone)->toDateString();
        [, $weekEnd] = Periods::window(ReportPeriod::Weekly, $today);
        [$monthFrom, $monthTo] = Periods::window(ReportPeriod::Monthly, $today);

        $sessions = $this->calendar->sessionsOf($user->id, $today, CarbonImmutable::createFromFormat('!Y-m-d', $today)->addDays(14)->toDateString())
            ->sortBy('starts_at')->values();
        $upcoming = $sessions->filter(fn (ScheduledSession $session) => $session->status === SessionStatus::Scheduled && $session->ends_at->greaterThan($now) && $session->getAttribute('my_absence_id') === null);
        $next = $upcoming->first();

        $this->attendance->refresh();
        $month = $this->facts->between($organization->id, $monthFrom, $monthTo, ['member' => $user->id]);

        return [
            'today' => $today,
            'next_session' => $next ? [...(new ScheduledSessionResource($next))->resolve($request), 'hosts' => $this->hosts($organization->id, $next, $user->id)] : null,
            'sessions_today' => ScheduledSessionResource::collection($sessions->filter(fn (ScheduledSession $session) => $session->local_date->toDateString() === $today)->values())->resolve($request),
            'month' => [
                ...Metrics::of($month),
                'minimum_attendance_percent' => (int) OrganizationSettings::fromOrganization($organization)->attendance['minimum_attendance_percent'],
            ],
            'sessions_left_this_week' => $upcoming->filter(fn (ScheduledSession $session) => $session->local_date->toDateString() <= $weekEnd)->count(),
            'students' => $withStudents ? $this->students($organization, $user, $today, $request) : null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function students(Organization $organization, User $mentor, string $today, Request $request): array
    {
        $records = $this->queries->hostedBy($organization->id, $mentor->id, $today)->flatMap(fn (array $group) => $group['records']);
        $expected = $records->reject(fn (AttendanceRecord $record) => $record->status === AttendanceStatus::Excused)->pluck('user_id')->unique();
        $online = $this->attendance->onlineUserIds($organization->id);
        $minimum = (int) OrganizationSettings::fromOrganization($organization)->attendance['minimum_attendance_percent'];

        [$weekFrom, $weekTo] = Periods::window(ReportPeriod::Weekly, $today);
        [$monthFrom, $monthTo] = Periods::window(ReportPeriod::Monthly, $today);
        $month = $this->facts->between($organization->id, min($weekFrom, $monthFrom), max($weekTo, $monthTo), ['hosted_by' => $mentor->id]);

        $followUp = collect();
        foreach ($month->groupBy('user_id') as $userId => $facts) {
            $name = $facts->first()->name;
            $lateThisWeek = $facts->filter(fn (object $fact) => $fact->date >= $weekFrom && $fact->date <= $weekTo && $fact->status === 'late' && $fact->final)->count();
            $rate = Metrics::of($facts->filter(fn (object $fact) => $fact->date >= $monthFrom && $fact->date <= $monthTo))['attendance_rate'];

            if ($lateThisWeek >= self::REPEATED_LATENESS) {
                $followUp->push(['member' => ['id' => $userId, 'name' => $name], 'reason' => 'late_repeatedly', 'count' => $lateThisWeek]);
            }
            if ($rate !== null && $rate < $minimum) {
                $followUp->push(['member' => ['id' => $userId, 'name' => $name], 'reason' => 'below_minimum', 'rate' => $rate]);
            }
        }

        CorrectionRequest::query()
            ->where('status', CorrectionStatus::Pending)
            ->where('requested_by', $mentor->id)
            ->with('record.user:id,name', 'record.session:id,local_date')
            ->get()
            ->each(fn (CorrectionRequest $item) => $followUp->push([
                'member' => ['id' => $item->record->user_id, 'name' => $item->record->user->name],
                'reason' => 'under_review',
                'date' => $item->record->session->local_date->toDateString(),
            ]));

        return [
            'expected' => $expected->count(),
            'present_now' => $expected->intersect($online)->count(),
            'present' => $records->filter(fn (AttendanceRecord $record) => $record->first_join_at !== null)->pluck('user_id')->unique()->count(),
            'late_today' => $records->where('status', AttendanceStatus::Late)->count(),
            'follow_up' => $followUp->values(),
        ];
    }

    /**
     * Mentors of a session other than the viewer ("with Omar Haddad").
     *
     * @return array<int, string>
     */
    private function hosts(string $organizationId, ScheduledSession $session, string $viewerId): array
    {
        $members = $session->members()->where('users.id', '!=', $viewerId)->get(['users.id', 'users.name']);
        $roles = $this->roles->forUsers($organizationId, $members->pluck('id')->all());

        return $members->filter(fn (User $member) => ($roles[$member->id] ?? null) === OrganizationRole::Mentor->value)->pluck('name')->values()->all();
    }

    /**
     * Who is in the office now, with role and team.
     *
     * @param  array<int, string>  $userIds
     * @return Collection<int, array<string, mixed>>
     */
    private function members(string $organizationId, array $userIds): Collection
    {
        $roles = $this->roles->forUsers($organizationId, $userIds);

        return OrganizationMember::query()
            ->where('organization_id', $organizationId)
            ->where('status', MemberStatus::Active)
            ->whereIn('user_id', $userIds)
            ->with(['user:id,name', 'team:id,name,slug'])
            ->get()
            ->map(fn (OrganizationMember $member) => [
                'id' => $member->user_id,
                'name' => $member->user->name,
                'role' => $roles[$member->user_id] ?? null,
                'team' => $member->team?->name,
            ])
            ->sortBy('name')
            ->values();
    }
}
