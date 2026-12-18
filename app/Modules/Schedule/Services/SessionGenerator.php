<?php

namespace App\Modules\Schedule\Services;

use App\Modules\Organization\Enums\MemberStatus;
use App\Modules\Organization\Models\OrganizationMember;
use App\Modules\Schedule\Enums\ScheduleKind;
use App\Modules\Schedule\Models\Absence;
use App\Modules\Schedule\Models\Holiday;
use App\Modules\Schedule\Models\Schedule;
use App\Modules\Schedule\Models\ScheduledSession;
use Carbon\CarbonImmutable;
use Carbon\CarbonPeriod;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Turns schedule rules into scheduled sessions. Idempotent: running it again changes nothing.
 *
 * Rules (SRS §5.1, §5.3):
 *  - Sessions exist for the coming WINDOW_DAYS (a daily command keeps the window filled);
 *    the calendar can ask for a range further ahead.
 *  - Local date + local time in the schedule's timezone → UTC, so daylight-saving changes are respected.
 *  - Holidays get no session.
 *  - A session that has STARTED is never touched again: its times, policy snapshot and expected members
 *    are history. Edits apply to sessions that haven't started ("changes apply forward").
 *  - Expected members = listed members + members of listed teams, active memberships only, resolved when
 *    the session is (re)generated; approved absences mark a member as excused for that session.
 *  - Must run inside the organization's tenant context.
 */
final class SessionGenerator
{
    public const WINDOW_DAYS = 56;

    /** Generate / refresh the sessions of one schedule from today up to $until (default: the window). */
    public function sync(Schedule $schedule, ?CarbonImmutable $until = null): void
    {
        $today = CarbonImmutable::now($schedule->timezone)->startOfDay();
        $until ??= $today->addDays(self::WINDOW_DAYS);

        DB::transaction(function () use ($schedule, $today, $until): void {
            $dates = $schedule->trashed() ? collect() : $this->dates($schedule, $today, $until);
            $members = $schedule->trashed() ? [] : $this->expectedMembers($schedule);

            /** @var Collection<string, ScheduledSession> $existing */
            $existing = $schedule->sessions()->where('local_date', '>=', $today->toDateString())->get()
                ->keyBy(fn (ScheduledSession $session) => $session->local_date->toDateString());

            foreach ($dates as $date) {
                $session = $existing->get($date);

                if ($session?->hasStarted()) {
                    continue;
                }

                [$startsAt, $endsAt] = $this->times($schedule, $date);

                $session ??= new ScheduledSession(['schedule_id' => $schedule->id, 'local_date' => $date]);
                $session->fill([
                    'starts_at' => $startsAt,
                    'ends_at' => $endsAt,
                    'title' => $schedule->title,
                    'room_id' => $schedule->room_id,
                    'policy' => $schedule->policy(),
                ])->save();

                $this->syncMembers($session, $members);
            }

            // Future sessions that no longer match the rule (day removed, holiday, schedule deleted) go away.
            $stale = $existing->reject(fn (ScheduledSession $session, string $date) => $dates->contains($date) || $session->hasStarted());
            ScheduledSession::query()->whereKey($stale->pluck('id'))->delete();
        });
    }

    /** Refresh every schedule of the current organization (daily command, holidays). */
    public function syncAll(?CarbonImmutable $until = null): void
    {
        Schedule::query()->each(fn (Schedule $schedule) => $this->sync($schedule, $until));
    }

    /**
     * Marks (or clears) "excused" on the sessions an absence covers, whether they started or not:
     * an approved absence is a reasoned, audited exception (SRS §5.3).
     */
    public function applyAbsence(Absence $absence, bool $remove = false): void
    {
        $sessionIds = ScheduledSession::query()
            ->whereBetween('local_date', [$absence->starts_on->toDateString(), $absence->ends_on->toDateString()])
            ->pluck('id');

        DB::table('scheduled_session_members')
            ->whereIn('scheduled_session_id', $sessionIds)
            ->where('user_id', $absence->user_id)
            ->when($remove, fn ($query) => $query->where('absence_id', $absence->id))
            ->update(['absence_id' => $remove ? null : $absence->id]);
    }

    /**
     * Local dates (Y-m-d) the schedule runs on between $from and $until, without holidays.
     *
     * @return Collection<int, string>
     */
    public function dates(Schedule $schedule, CarbonImmutable $from, CarbonImmutable $until): Collection
    {
        $start = max($from->toDateString(), $schedule->starts_on->toDateString());
        $end = min($until->toDateString(), $schedule->ends_on?->toDateString() ?? $until->toDateString());

        if ($start > $end) {
            return collect();
        }

        $holidays = Holiday::query()->whereBetween('date', [$start, $end])->pluck('date')->map->toDateString();
        $days = $schedule->kind === ScheduleKind::OneOff ? null : array_map('intval', $schedule->days ?? []);

        return collect(CarbonPeriod::create($start, $end))
            ->filter(fn ($date) => $days === null || in_array($date->dayOfWeek, $days, true))
            ->map(fn ($date) => $date->toDateString())
            ->reject(fn (string $date) => $holidays->contains($date))
            ->values();
    }

    /**
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    private function times(Schedule $schedule, string $date): array
    {
        $start = CarbonImmutable::createFromFormat('Y-m-d H:i', $date.' '.$schedule->startTime(), $schedule->timezone);
        $end = CarbonImmutable::createFromFormat('Y-m-d H:i', $date.' '.$schedule->endTime(), $schedule->timezone);

        return [$start->utc(), $end->utc()];
    }

    /**
     * Active members listed directly or through a team.
     *
     * @return array<int, string>
     */
    private function expectedMembers(Schedule $schedule): array
    {
        $participants = $schedule->participantIds();

        return OrganizationMember::query()
            ->where('organization_id', $schedule->organization_id)
            ->where('status', MemberStatus::Active)
            ->where(fn ($query) => $query
                ->whereIn('user_id', $participants['users'])
                ->orWhereIn('team_id', $participants['teams']))
            ->pluck('user_id')
            ->unique()
            ->values()
            ->all();
    }

    /**
     * @param  array<int, string>  $userIds
     */
    private function syncMembers(ScheduledSession $session, array $userIds): void
    {
        $date = $session->local_date->toDateString();
        $absences = Absence::query()
            ->whereIn('user_id', $userIds)
            ->where('starts_on', '<=', $date)
            ->where('ends_on', '>=', $date)
            ->pluck('id', 'user_id');

        $session->members()->sync(collect($userIds)->mapWithKeys(fn (string $id) => [$id => ['absence_id' => $absences->get($id)]])->all());
    }
}
