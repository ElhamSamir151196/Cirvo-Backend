<?php

namespace App\Modules\Attendance\Http\Controllers\Api\V1;

use App\Modules\Attendance\Actions\AdjustAttendanceAction;
use App\Modules\Attendance\Http\Requests\AdjustAttendanceRequest;
use App\Modules\Attendance\Http\Requests\AttendanceDayRequest;
use App\Modules\Attendance\Http\Resources\AttendanceRecordResource;
use App\Modules\Attendance\Models\AttendanceRecord;
use App\Modules\Attendance\Services\AttendanceQueries;
use App\Modules\Organization\Http\Concerns\InteractsWithOrganization;
use App\Shared\Http\Controllers\ApiController;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Admin attendance: one day of every session, corrections and CSV export.
 *
 * @tags Attendance
 */
final class AttendanceController extends ApiController
{
    use InteractsWithOrganization;

    public const CSV_COLUMNS = ['member', 'role', 'team', 'session', 'date', 'scheduled_start', 'first_join', 'counted_lateness_min', 'connected_min', 'break_min', 'idle_min', 'disconnects', 'status', 'adjusted'];

    public function __construct(
        private readonly AttendanceQueries $queries,
        private readonly AdjustAttendanceAction $adjust,
    ) {}

    /**
     * Every member's attendance on one local `date` (default: today in the organization's timezone),
     * filtered by `team` (slug), `role` and `status`. `meta.counts` has the number per status
     * (before the status filter). Statuses are final only after each session's verification window
     * (`final`). Requires `attendance.adjust`.
     */
    public function index(AttendanceDayRequest $request): JsonResponse
    {
        $date = $this->date($request);
        $day = $this->queries->day($this->organization($request)->id, $date, $request->only(['team', 'role', 'status']));

        return $this->ok(AttendanceRecordResource::collection($day['records']), meta: ['date' => $date, 'counts' => $day['counts']]);
    }

    /** The same day as CSV (local times, minutes). Requires `reports.export`. */
    public function export(AttendanceDayRequest $request): StreamedResponse
    {
        $date = $this->date($request);
        $records = $this->queries->day($this->organization($request)->id, $date, $request->only(['team', 'role', 'status']))['records'];
        $rows = AttendanceRecordResource::collection($records)->resolve($request);

        return response()->streamDownload(function () use ($rows): void {
            $out = fopen('php://output', 'w');
            fputcsv($out, self::CSV_COLUMNS, escape: '');
            foreach ($rows as $row) {
                fputcsv($out, [
                    $row['member']['name'], $row['member']['role'] ?? '', $row['member']['team']['name'] ?? '',
                    $row['session']['title'], $row['session']['date'], $row['session']['start_time'], $row['first_join'] ?? '',
                    $row['counted_lateness_minutes'], $row['connected_minutes'], $row['break_minutes'], $row['idle_minutes'],
                    $row['disconnects'], $row['status'], $row['adjusted'] ? 'yes' : 'no',
                ], escape: '');
            }
            fclose($out);
        }, "attendance-{$date}.csv", ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** One record with its correction history. Requires `attendance.adjust`. */
    public function show(AttendanceRecord $record): JsonResponse
    {
        return $this->ok(new AttendanceRecordResource($record->load(['session.schedule', 'session.room', 'user', 'pendingRequest.requester', 'adjustments.actor'])));
    }

    /**
     * Correct a record: `status`, `first_join` ("HH:MM" local, or null = never joined) and/or
     * `connected_minutes`, with a required `reason`. Corrections win over later recalculation, resolve
     * pending edit requests and are audited. Requires `attendance.adjust`.
     */
    public function adjust(AdjustAttendanceRequest $request, AttendanceRecord $record): JsonResponse
    {
        $record->load('session');
        $record = $this->adjust->execute($record, $request->adjustment($record), $this->actor($request));

        return $this->ok(
            new AttendanceRecordResource($record->load(['session.schedule', 'session.room', 'user', 'pendingRequest.requester', 'adjustments.actor'])),
            __('api.attendance.adjusted'),
        );
    }

    private function date(Request $request): string
    {
        return $request->input('date') ?? CarbonImmutable::now($this->organization($request)->timezone)->toDateString();
    }
}
