<?php

namespace App\Modules\Attendance\Actions;

use App\Models\User;
use App\Modules\Attendance\DTOs\AdjustmentData;
use App\Modules\Attendance\Enums\CorrectionStatus;
use App\Modules\Attendance\Enums\EventSource;
use App\Modules\Attendance\Enums\PresenceEventType;
use App\Modules\Attendance\Models\AttendanceAdjustment;
use App\Modules\Attendance\Models\AttendanceEvent;
use App\Modules\Attendance\Models\AttendanceRecord;
use App\Modules\Attendance\Models\CorrectionRequest;
use App\Modules\Attendance\Services\AttendanceService;
use App\Modules\Audit\Enums\AuditAction;
use App\Modules\Audit\Services\AuditLogger;
use Illuminate\Support\Facades\DB;

/**
 * An authorized, reasoned correction (SRS §5.2 "Manual Adjustment", §13.1). The values go into the
 * record's overrides (they win over every later recalculation), and the change is kept three times:
 * an adjustment row (before / after / reason), a `manual_adjustment` event and an audit log entry.
 * Pending "Request edit"s on the record are resolved by it.
 */
final class AdjustAttendanceAction
{
    public function __construct(
        private readonly AttendanceService $attendance,
        private readonly AuditLogger $audit,
    ) {}

    public function execute(AttendanceRecord $record, AdjustmentData $data, User $actor, ?CorrectionRequest $approving = null): AttendanceRecord
    {
        return DB::transaction(function () use ($record, $data, $actor, $approving): AttendanceRecord {
            $record = AttendanceRecord::query()->lockForUpdate()->findOrFail($record->id);
            $before = $this->snapshot($record);

            $overrides = $record->overrides ?? [];
            if ($data->status !== null) {
                $overrides['status'] = $data->status->value;
            }
            if ($data->firstJoinAt !== false) {
                $overrides['first_join_at'] = $data->firstJoinAt;
            }
            if ($data->connectedSeconds !== null) {
                $overrides['connected_seconds'] = $data->connectedSeconds;
            }
            $record->forceFill(['overrides' => $overrides])->save();

            CorrectionRequest::query()
                ->where('attendance_record_id', $record->id)
                ->where('status', CorrectionStatus::Pending)
                ->update([
                    'status' => CorrectionStatus::Approved,
                    'decided_by' => $actor->id,
                    'decided_at' => now(),
                    'decision_note' => $approving === null ? __('api.attendance.resolved_by_adjustment') : null,
                ]);

            $record = $this->attendance->recalculateRecord($record);
            $after = $this->snapshot($record);

            AttendanceAdjustment::query()->create([
                'attendance_record_id' => $record->id,
                'actor_id' => $actor->id,
                'reason' => $data->reason,
                'before' => $before,
                'after' => $after,
            ]);

            AttendanceEvent::query()->create([
                'user_id' => $record->user_id,
                'connection_id' => 'admin',
                'type' => PresenceEventType::ManualAdjustment,
                'source' => EventSource::Admin,
                'occurred_at' => now(),
                'metadata' => ['attendance_record_id' => $record->id, 'actor_id' => $actor->id],
            ]);

            $this->audit->record(
                AuditAction::AttendanceAdjusted, $record, $record->user->name.' · '.$record->session->title,
                $before, $after, $data->reason, $actor,
            );

            return $record;
        });
    }

    /**
     * @return array<string, mixed>
     */
    private function snapshot(AttendanceRecord $record): array
    {
        $timezone = $record->session->policy['timezone'];

        return [
            'status' => $record->status->value,
            'first_join' => $record->first_join_at?->setTimezone($timezone)->format('H:i'),
            'counted_lateness_minutes' => (int) ceil($record->counted_lateness_seconds / 60),
            'connected_minutes' => intdiv($record->connected_seconds, 60),
        ];
    }
}
