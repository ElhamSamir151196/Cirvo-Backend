<?php

namespace App\Modules\Attendance\Http\Controllers\Api\V1;

use App\Modules\Attendance\Actions\CorrectionRequestAction;
use App\Modules\Attendance\Enums\CorrectionStatus;
use App\Modules\Attendance\Http\Requests\CorrectionRequestRequest;
use App\Modules\Attendance\Http\Resources\AttendanceRecordResource;
use App\Modules\Attendance\Models\AttendanceRecord;
use App\Modules\Attendance\Models\CorrectionRequest;
use App\Modules\Member\Support\MemberRoles;
use App\Modules\Organization\Enums\OrganizationRole;
use App\Modules\Organization\Http\Concerns\InteractsWithOrganization;
use App\Shared\Http\Controllers\ApiController;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * "Request edit" (mentors) and its decision (admins).
 *
 * @tags Attendance
 */
final class CorrectionRequestController extends ApiController
{
    use InteractsWithOrganization;

    public function __construct(
        private readonly CorrectionRequestAction $requests,
        private readonly MemberRoles $roles,
    ) {}

    /** Pending edit requests, oldest first, each with its record. Requires `attendance.adjust`. */
    public function index(Request $request): JsonResponse
    {
        $pending = CorrectionRequest::query()
            ->where('status', CorrectionStatus::Pending)
            ->with(['requester:id,name', 'record.session.schedule', 'record.session.room', 'record.user:id,name'])
            ->oldest()
            ->get();

        return $this->ok($pending->map(fn (CorrectionRequest $item) => [
            'id' => $item->id,
            'requested_status' => $item->requested_status?->value,
            'reason' => $item->reason,
            'requested_by' => $item->requester?->name,
            'created_at' => $item->created_at->toIso8601String(),
            'record' => (new AttendanceRecordResource($item->record))->resolve($request),
        ])->values());
    }

    /**
     * Ask an admin to correct a student's record of a session you're part of, with a `reason` and
     * optionally the `status` you think is right. One pending request per record.
     * Requires `attendance.view_students`.
     */
    public function store(CorrectionRequestRequest $request, AttendanceRecord $record): JsonResponse
    {
        $actor = $this->actor($request);
        $organizationId = $this->organization($request)->id;

        $isPartOfSession = DB::table('scheduled_session_members')
            ->where('scheduled_session_id', $record->scheduled_session_id)
            ->where('user_id', $actor->id)
            ->exists();
        $isStudent = ($this->roles->forUsers($organizationId, [$record->user_id])[$record->user_id] ?? null) === OrganizationRole::Student->value;
        abort_unless($isPartOfSession && $isStudent, 404);

        $this->requests->request($record, $request->status(), (string) $request->input('reason'), $actor);

        return $this->created(
            new AttendanceRecordResource($record->refresh()->load(['session.schedule', 'session.room', 'user', 'pendingRequest.requester'])),
            __('api.attendance.requested'),
        );
    }

    /** Approve: applies the requested (or the given) `status` as a correction. Requires `attendance.adjust`. */
    public function approve(CorrectionRequestRequest $request, CorrectionRequest $correctionRequest): JsonResponse
    {
        $record = $this->requests->approve($correctionRequest, $request->status(), $this->actor($request));

        return $this->ok(new AttendanceRecordResource($record->load(['session.schedule', 'session.room', 'user'])), __('api.attendance.approved'));
    }

    /** Reject with an optional note (`reason`). Requires `attendance.adjust`. */
    public function reject(CorrectionRequestRequest $request, CorrectionRequest $correctionRequest): JsonResponse
    {
        $record = $this->requests->reject($correctionRequest, $request->input('reason'), $this->actor($request));

        return $this->ok(new AttendanceRecordResource($record->load(['session.schedule', 'session.room', 'user'])), __('api.attendance.rejected'));
    }
}
