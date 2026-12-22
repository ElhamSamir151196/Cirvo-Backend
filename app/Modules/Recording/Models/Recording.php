<?php

namespace App\Modules\Recording\Models;

use App\Models\User;
use App\Modules\Recording\Enums\RecordingStatus;
use App\Modules\Workspace\Models\Room;
use App\Shared\Traits\BelongsToOrganization;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $organization_id
 * @property ?string $room_id
 * @property ?string $scheduled_session_id
 * @property ?string $host_id
 * @property string $title
 * @property string $mime_type
 * @property RecordingStatus $status
 * @property ?string $error
 * @property int $attempts
 * @property Carbon $started_at
 * @property ?Carbon $ended_at
 * @property ?int $duration_seconds
 * @property ?int $size_bytes
 * @property int $uploaded_bytes
 * @property ?string $upload_url
 * @property ?string $drive_file_id
 * @property ?string $drive_url
 * @property Carbon $last_activity_at
 * @property-read ?User $host
 * @property-read ?Room $room
 */
#[Fillable(['room_id', 'scheduled_session_id', 'host_id', 'title', 'mime_type', 'status', 'error', 'attempts', 'started_at', 'ended_at', 'duration_seconds', 'size_bytes', 'uploaded_bytes', 'upload_url', 'drive_file_id', 'drive_url', 'last_activity_at'])]
class Recording extends Model
{
    use BelongsToOrganization, HasUuids;

    /** Silence from the host's browser after which the recording counts as waiting for it. */
    public const QUIET_MINUTES = 3;

    /** @var array<string, mixed> */
    protected $attributes = ['attempts' => 0, 'uploaded_bytes' => 0];

    /** @var list<string> */
    protected $hidden = ['upload_url'];

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return [
            'status' => RecordingStatus::class,
            'started_at' => 'datetime',
            'ended_at' => 'datetime',
            'last_activity_at' => 'datetime',
            'attempts' => 'integer',
            'duration_seconds' => 'integer',
            'size_bytes' => 'integer',
            'uploaded_bytes' => 'integer',
            'upload_url' => 'encrypted',
        ];
    }

    /** Not uploaded, and the browser that has the file hasn't been heard from lately (closed, offline). */
    public function waitsForHost(): bool
    {
        return $this->status !== RecordingStatus::Uploaded && $this->last_activity_at->lt(now()->subMinutes(self::QUIET_MINUTES));
    }

    /**
     * People see what they hosted or took part in.
     *
     * @param  Builder<Recording>  $query
     */
    public function scopeVisibleTo(Builder $query, User $user): void
    {
        $query->where(fn (Builder $q) => $q->where('host_id', $user->id)
            ->orWhereHas('participants', fn (Builder $p) => $p->whereKey($user->id)));
    }

    /** @return BelongsTo<User, $this> */
    public function host(): BelongsTo
    {
        return $this->belongsTo(User::class, 'host_id');
    }

    /** @return BelongsTo<Room, $this> */
    public function room(): BelongsTo
    {
        return $this->belongsTo(Room::class);
    }

    /** @return BelongsToMany<User, $this> */
    public function participants(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'recording_participants');
    }
}
