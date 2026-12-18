<?php

namespace App\Modules\Attendance\Models;

use App\Models\User;
use App\Modules\Attendance\Enums\AttendanceStatus;
use App\Modules\Attendance\Enums\CorrectionStatus;
use App\Shared\Traits\BelongsToOrganization;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A mentor's "Request edit" on a student's record, decided by an admin.
 *
 * @property string $id
 * @property string $attendance_record_id
 * @property ?AttendanceStatus $requested_status
 * @property string $reason
 * @property CorrectionStatus $status
 * @property ?string $decision_note
 * @property ?Carbon $decided_at
 * @property Carbon $created_at
 * @property-read AttendanceRecord $record
 * @property-read ?User $requester
 */
#[Fillable(['attendance_record_id', 'requested_by', 'requested_status', 'reason', 'status', 'decided_by', 'decided_at', 'decision_note'])]
class CorrectionRequest extends Model
{
    use BelongsToOrganization, HasUuids;

    protected $table = 'attendance_correction_requests';

    /** @var array<string, mixed> */
    protected $attributes = ['status' => 'pending'];

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return [
            'requested_status' => AttendanceStatus::class,
            'status' => CorrectionStatus::class,
            'decided_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<AttendanceRecord, $this> */
    public function record(): BelongsTo
    {
        return $this->belongsTo(AttendanceRecord::class, 'attendance_record_id');
    }

    /** @return BelongsTo<User, $this> */
    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }
}
