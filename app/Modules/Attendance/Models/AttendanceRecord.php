<?php

namespace App\Modules\Attendance\Models;

use App\Models\User;
use App\Modules\Attendance\Enums\AttendanceStatus;
use App\Modules\Attendance\Enums\CorrectionStatus;
use App\Modules\Schedule\Models\ScheduledSession;
use App\Shared\Traits\BelongsToOrganization;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * The attendance of one member at one scheduled session. Calculated from presence events by
 * AttendanceService until `finalized_at`; `overrides` ({status?, first_join_at?, connected_seconds?})
 * are audited manual corrections and always win over the calculation.
 *
 * @property string $id
 * @property string $scheduled_session_id
 * @property string $user_id
 * @property ?Carbon $first_join_at
 * @property ?Carbon $last_leave_at
 * @property int $raw_lateness_seconds
 * @property int $counted_lateness_seconds
 * @property int $connected_seconds
 * @property int $break_seconds
 * @property int $idle_seconds
 * @property int $disconnects
 * @property AttendanceStatus $status
 * @property ?string $review_reason
 * @property ?array<string, mixed> $overrides
 * @property ?Carbon $finalized_at
 * @property-read ScheduledSession $session
 * @property-read User $user
 * @property-read ?CorrectionRequest $pendingRequest
 */
#[Fillable(['scheduled_session_id', 'user_id', 'first_join_at', 'last_leave_at', 'raw_lateness_seconds', 'counted_lateness_seconds', 'connected_seconds', 'break_seconds', 'idle_seconds', 'disconnects', 'status', 'review_reason', 'overrides', 'calculated_at', 'finalized_at'])]
class AttendanceRecord extends Model
{
    use BelongsToOrganization, HasUuids;

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return [
            'first_join_at' => 'datetime',
            'last_leave_at' => 'datetime',
            'raw_lateness_seconds' => 'integer',
            'counted_lateness_seconds' => 'integer',
            'connected_seconds' => 'integer',
            'break_seconds' => 'integer',
            'idle_seconds' => 'integer',
            'disconnects' => 'integer',
            'status' => AttendanceStatus::class,
            'overrides' => 'array',
            'calculated_at' => 'datetime',
            'finalized_at' => 'datetime',
        ];
    }

    public function isAdjusted(): bool
    {
        return ! empty($this->overrides);
    }

    /** @return BelongsTo<ScheduledSession, $this> */
    public function session(): BelongsTo
    {
        return $this->belongsTo(ScheduledSession::class, 'scheduled_session_id');
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return HasMany<AttendanceAdjustment, $this> */
    public function adjustments(): HasMany
    {
        return $this->hasMany(AttendanceAdjustment::class)->latest('created_at');
    }

    /** @return HasMany<CorrectionRequest, $this> */
    public function correctionRequests(): HasMany
    {
        return $this->hasMany(CorrectionRequest::class)->latest();
    }

    /**
     * The waiting "Request edit" (at most one per record, see CorrectionRequestAction).
     *
     * @return HasOne<CorrectionRequest, $this>
     */
    public function pendingRequest(): HasOne
    {
        return $this->hasOne(CorrectionRequest::class)->where('status', CorrectionStatus::Pending);
    }
}
