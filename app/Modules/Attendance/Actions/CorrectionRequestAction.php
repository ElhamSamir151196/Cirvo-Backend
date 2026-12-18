<?php

namespace App\Modules\Attendance\Actions;

use App\Models\User;
use App\Modules\Attendance\DTOs\AdjustmentData;
use App\Modules\Attendance\Enums\AttendanceStatus;
use App\Modules\Attendance\Enums\CorrectionStatus;
use App\Modules\Attendance\Exceptions\CorrectionAlreadyPending;
use App\Modules\Attendance\Exceptions\CorrectionNotPending;
use App\Modules\Attendance\Models\AttendanceRecord;
use App\Modules\Attendance\Models\CorrectionRequest;
use App\Modules\Attendance\Services\AttendanceService;
use App\Modules\Audit\Enums\AuditAction;
use App\Modules\Audit\Services\AuditLogger;
use Illuminate\Support\Facades\DB;

/** "Request edit": a mentor asks, an admin approves (applying the correction) or rejects. */
final class CorrectionRequestAction
{
    public function __construct(
        private readonly AttendanceService $attendance,
        private readonly AdjustAttendanceAction $adjust,
        private readonly AuditLogger $audit,
    ) {}

    public function request(AttendanceRecord $record, ?AttendanceStatus $status, string $reason, User $actor): CorrectionRequest
    {
        return DB::transaction(function () use ($record, $status, $reason, $actor): CorrectionRequest {
            AttendanceRecord::query()->lockForUpdate()->findOrFail($record->id);

            if (CorrectionRequest::query()->where('attendance_record_id', $record->id)->where('status', CorrectionStatus::Pending)->exists()) {
                throw new CorrectionAlreadyPending;
            }

            $request = CorrectionRequest::query()->create([
                'attendance_record_id' => $record->id,
                'requested_by' => $actor->id,
                'requested_status' => $status,
                'reason' => $reason,
            ]);

            $this->attendance->recalculateRecord($record);
            $this->audit->record(AuditAction::CorrectionRequested, $record, $record->user->name.' · '.$record->session->title,
                after: ['requested_status' => $status?->value], reason: $reason, actor: $actor);

            return $request;
        });
    }

    public function approve(CorrectionRequest $request, ?AttendanceStatus $status, User $actor): AttendanceRecord
    {
        $this->ensurePending($request);
        $record = $this->adjust->execute(
            $request->record,
            new AdjustmentData(reason: $request->reason, status: $status ?? $request->requested_status),
            $actor,
            approving: $request,
        );
        $this->audit->record(AuditAction::CorrectionApproved, $record, $record->user->name.' · '.$record->session->title, reason: $request->reason, actor: $actor);

        return $record;
    }

    public function reject(CorrectionRequest $request, ?string $note, User $actor): AttendanceRecord
    {
        return DB::transaction(function () use ($request, $note, $actor): AttendanceRecord {
            $this->ensurePending($request);
            $request->fill(['status' => CorrectionStatus::Rejected, 'decided_by' => $actor->id, 'decided_at' => now(), 'decision_note' => $note])->save();

            $record = $this->attendance->recalculateRecord($request->record);
            $this->audit->record(AuditAction::CorrectionRejected, $record, $record->user->name.' · '.$record->session->title, reason: $note, actor: $actor);

            return $record;
        });
    }

    private function ensurePending(CorrectionRequest $request): void
    {
        if ($request->status !== CorrectionStatus::Pending) {
            throw new CorrectionNotPending;
        }
    }
}
