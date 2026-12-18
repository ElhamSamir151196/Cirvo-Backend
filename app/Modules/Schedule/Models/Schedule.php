<?php

namespace App\Modules\Schedule\Models;

use App\Models\User;
use App\Modules\Member\Models\Team;
use App\Modules\Schedule\Enums\ScheduleColor;
use App\Modules\Schedule\Enums\ScheduleKind;
use App\Modules\Workspace\Models\Room;
use App\Shared\Casts\LocalDate;
use App\Shared\Traits\BelongsToOrganization;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * A schedule rule: who is expected, which days, from–to (local time in `timezone`) and the policy.
 * Sessions are generated from it by SessionGenerator; editing it only changes sessions that haven't started.
 *
 * @property string $id
 * @property string $organization_id
 * @property string $title
 * @property ScheduleColor $color
 * @property ScheduleKind $kind
 * @property ?string $room_id
 * @property string $timezone
 * @property ?array<int, int> $days
 * @property string $start_time
 * @property string $end_time
 * @property CarbonImmutable $starts_on
 * @property ?CarbonImmutable $ends_on
 * @property int $grace_minutes
 * @property int $minimum_attendance_percent
 * @property int $break_minutes
 * @property-read ?Room $room
 */
#[Fillable(['title', 'color', 'kind', 'room_id', 'timezone', 'days', 'start_time', 'end_time', 'starts_on', 'ends_on', 'grace_minutes', 'minimum_attendance_percent', 'break_minutes'])]
class Schedule extends Model
{
    use BelongsToOrganization, HasUuids, SoftDeletes;

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return [
            'color' => ScheduleColor::class,
            'kind' => ScheduleKind::class,
            'days' => 'array',
            'starts_on' => LocalDate::class,
            'ends_on' => LocalDate::class,
            'grace_minutes' => 'integer',
            'minimum_attendance_percent' => 'integer',
            'break_minutes' => 'integer',
        ];
    }

    /** "09:00" — databases return "09:00:00". */
    public function startTime(): string
    {
        return substr($this->start_time, 0, 5);
    }

    public function endTime(): string
    {
        return substr($this->end_time, 0, 5);
    }

    /**
     * The policy copied into every generated session.
     *
     * @return array<string, int|string>
     */
    public function policy(): array
    {
        return [
            'timezone' => $this->timezone,
            'start_time' => $this->startTime(),
            'end_time' => $this->endTime(),
            'grace_minutes' => $this->grace_minutes,
            'minimum_attendance_percent' => $this->minimum_attendance_percent,
            'break_minutes' => $this->break_minutes,
        ];
    }

    /** @return BelongsTo<Room, $this> */
    public function room(): BelongsTo
    {
        return $this->belongsTo(Room::class);
    }

    /** @return HasMany<ScheduledSession, $this> */
    public function sessions(): HasMany
    {
        return $this->hasMany(ScheduledSession::class);
    }

    /** @return array{users: array<int, string>, teams: array<int, string>} */
    public function participantIds(): array
    {
        $rows = DB::table('schedule_participants')->where('schedule_id', $this->id)->get();

        return [
            'users' => $rows->where('participant_type', 'user')->pluck('participant_id')->values()->all(),
            'teams' => $rows->where('participant_type', 'team')->pluck('participant_id')->values()->all(),
        ];
    }

    /**
     * @param  array<int, string>  $userIds
     * @param  array<int, string>  $teamIds
     */
    public function syncParticipants(array $userIds, array $teamIds): void
    {
        DB::table('schedule_participants')->where('schedule_id', $this->id)->delete();
        DB::table('schedule_participants')->insert([
            ...array_map(fn ($id) => ['schedule_id' => $this->id, 'participant_type' => 'user', 'participant_id' => $id], array_values(array_unique($userIds))),
            ...array_map(fn ($id) => ['schedule_id' => $this->id, 'participant_type' => 'team', 'participant_id' => $id], array_values(array_unique($teamIds))),
        ]);
    }

    /**
     * Named participants of many schedules in two queries (for list resources).
     *
     * @param  Collection<int, Schedule>  $schedules
     */
    public static function loadParticipants(Collection $schedules): void
    {
        $rows = DB::table('schedule_participants')->whereIn('schedule_id', $schedules->pluck('id'))->get();
        $users = User::query()->whereIn('id', $rows->where('participant_type', 'user')->pluck('participant_id'))->get(['id', 'name'])->keyBy('id');
        $teams = Team::query()->whereIn('id', $rows->where('participant_type', 'team')->pluck('participant_id'))->get(['id', 'name', 'slug'])->keyBy('id');

        foreach ($schedules as $schedule) {
            $own = $rows->where('schedule_id', $schedule->id);
            $schedule->setAttribute('participants', [
                'users' => $own->where('participant_type', 'user')->map(fn ($row) => $users->get($row->participant_id))->filter()->map(fn (User $user) => ['id' => $user->id, 'name' => $user->name])->values()->all(),
                'teams' => $own->where('participant_type', 'team')->map(fn ($row) => $teams->get($row->participant_id))->filter()->map(fn (Team $team) => ['id' => $team->id, 'name' => $team->name, 'slug' => $team->slug])->values()->all(),
            ]);
        }
    }
}
