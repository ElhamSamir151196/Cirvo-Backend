<?php

namespace App\Modules\Schedule\Services;

use App\Modules\Member\Support\MemberRoles;
use App\Modules\Organization\Enums\OrganizationRole;
use App\Modules\Schedule\Models\Holiday;
use App\Modules\Schedule\Models\ScheduledSession;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Reads the calendar of the current organization. Ranges further ahead than the generated window are
 * generated first (up to a year ahead), so the calendar can be browsed forward week by week.
 */
final class Calendar
{
    public const MAX_DAYS_AHEAD = 366;

    public function __construct(
        private readonly SessionGenerator $generator,
        private readonly MemberRoles $roles,
    ) {}

    /**
     * All sessions between two local dates; `audience` = everyone | mentors | students.
     *
     * @return Collection<int, ScheduledSession>
     */
    public function sessions(string $organizationId, string $from, string $to, string $audience = 'everyone'): Collection
    {
        $this->ensureGenerated($to);

        $query = $this->range($from, $to)
            ->withCount(['members', 'members as excused_count' => fn (Builder $members) => $members->whereNotNull('scheduled_session_members.absence_id')]);

        if ($audience !== 'everyone') {
            $role = $audience === 'mentors' ? OrganizationRole::Mentor : OrganizationRole::Student;
            $userIds = $this->roles->userIdsWithRole($organizationId, $role);
            $query->whereHas('members', fn (Builder $members) => $members->whereIn('users.id', $userIds));
        }

        return $query->get();
    }

    /**
     * Sessions the user is expected at, with `my_absence_id`.
     *
     * @return Collection<int, ScheduledSession>
     */
    public function sessionsOf(string $userId, string $from, string $to): Collection
    {
        $this->ensureGenerated($to);

        return $this->range($from, $to)
            ->whereHas('members', fn (Builder $members) => $members->where('users.id', $userId))
            ->withCount('members')
            ->addSelect(['my_absence_id' => DB::table('scheduled_session_members')
                ->select('absence_id')
                ->whereColumn('scheduled_session_id', 'scheduled_sessions.id')
                ->where('user_id', $userId)
                ->limit(1)])
            ->get();
    }

    /**
     * @return Collection<int, Holiday>
     */
    public function holidays(string $from, string $to): Collection
    {
        return Holiday::query()->whereBetween('date', [$from, $to])->orderBy('date')->get();
    }

    /**
     * @return Builder<ScheduledSession>
     */
    private function range(string $from, string $to): Builder
    {
        return ScheduledSession::query()
            ->select('scheduled_sessions.*')
            ->with(['schedule', 'room'])
            ->whereBetween('local_date', [$from, $to])
            ->orderBy('starts_at');
    }

    private function ensureGenerated(string $to): void
    {
        $until = CarbonImmutable::parse($to);
        $window = CarbonImmutable::today()->addDays(SessionGenerator::WINDOW_DAYS);

        if ($until->greaterThan($window)) {
            $this->generator->syncAll(CarbonImmutable::today()->addDays(min(self::MAX_DAYS_AHEAD, (int) CarbonImmutable::today()->diffInDays($until))));
        }
    }
}
