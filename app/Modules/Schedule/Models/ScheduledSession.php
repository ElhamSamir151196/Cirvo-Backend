<?php

namespace App\Modules\Schedule\Models;

use App\Models\User;
use App\Modules\Schedule\Enums\SessionStatus;
use App\Modules\Workspace\Models\Room;
use App\Shared\Casts\LocalDate;
use App\Shared\Traits\BelongsToOrganization;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Carbon;

/**
 * One occurrence of a schedule. Times are UTC; `policy` is the schedule's policy when the session was
 * (re)generated before it started, so reports keep the rules that applied at the time (SRS §5.1).
 * A session alone never means anyone attended (SRS §13: "a schedule alone never creates a present event").
 *
 * @property string $id
 * @property string $organization_id
 * @property string $schedule_id
 * @property CarbonImmutable $local_date
 * @property Carbon $starts_at
 * @property Carbon $ends_at
 * @property string $title
 * @property ?string $room_id
 * @property array<string, int|string> $policy
 * @property SessionStatus $status
 * @property ?string $cancel_reason
 * @property-read Schedule $schedule
 * @property-read ?Room $room
 */
#[Fillable(['schedule_id', 'local_date', 'starts_at', 'ends_at', 'title', 'room_id', 'policy', 'status', 'cancel_reason'])]
class ScheduledSession extends Model
{
    use BelongsToOrganization, HasUuids;

    /** @var array<string, mixed> */
    protected $attributes = ['status' => 'scheduled'];

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return [
            'local_date' => LocalDate::class,
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'policy' => 'array',
            'status' => SessionStatus::class,
        ];
    }

    public function hasStarted(): bool
    {
        return $this->starts_at->isPast();
    }

    /** done | live | upcoming | cancelled — for clients. */
    public function phase(): string
    {
        return match (true) {
            $this->status === SessionStatus::Cancelled => 'cancelled',
            $this->ends_at->isPast() => 'done',
            $this->starts_at->isPast() => 'live',
            default => 'upcoming',
        };
    }

    /** @return BelongsTo<Schedule, $this> */
    public function schedule(): BelongsTo
    {
        return $this->belongsTo(Schedule::class)->withTrashed();
    }

    /** @return BelongsTo<Room, $this> */
    public function room(): BelongsTo
    {
        return $this->belongsTo(Room::class);
    }

    /** @return BelongsToMany<User, $this> */
    public function members(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'scheduled_session_members')->withPivot('absence_id');
    }
}
