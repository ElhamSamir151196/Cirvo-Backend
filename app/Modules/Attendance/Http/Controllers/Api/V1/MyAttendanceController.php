<?php

namespace App\Modules\Attendance\Http\Controllers\Api\V1;

use App\Modules\Attendance\Enums\AttendanceStatus;
use App\Modules\Attendance\Http\Requests\AttendanceDayRequest;
use App\Modules\Attendance\Http\Requests\MonthRequest;
use App\Modules\Attendance\Http\Resources\AttendanceRecordResource;
use App\Modules\Attendance\Models\AttendanceRecord;
use App\Modules\Attendance\Services\AttendanceQueries;
use App\Modules\Organization\Http\Concerns\InteractsWithOrganization;
use App\Shared\Http\Controllers\ApiController;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;

/**
 * "My attendance" (everyone) and "Students' attendance" (mentors).
 *
 * @tags Attendance
 */
final class MyAttendanceController extends ApiController
{
    use InteractsWithOrganization;

    /** When a day has several sessions, the calendar shows the one that needs the most attention. */
    private const DAY_PRIORITY = ['absent', 'partial', 'pending_review', 'late', 'excused', 'on_time', 'scheduled'];

    public function __construct(private readonly AttendanceQueries $queries) {}

    /**
     * The signed-in member's attendance in one `month` (YYYY-MM, default: this month in the
     * organization's timezone): a summary (`punctuality_rate` = on time ÷ final non-excused sessions),
     * one status per day for the calendar, and the sessions themselves, newest first, up to now.
     * The summary of the previous month is in `meta.previous` for the trend. Requires `attendance.view_own`.
     */
    public function month(MonthRequest $request): JsonResponse
    {
        $timezone = $this->organization($request)->timezone;
        $month = CarbonImmutable::createFromFormat('!Y-m', $request->input('month') ?? CarbonImmutable::now($timezone)->format('Y-m'), $timezone);
        $userId = $this->actor($request)->id;

        $records = $this->queries->ofMember($userId, $month->startOfMonth()->toDateString(), $month->endOfMonth()->toDateString());
        $previous = $this->queries->ofMember($userId, $month->subMonthNoOverflow()->startOfMonth()->toDateString(), $month->subMonthNoOverflow()->endOfMonth()->toDateString());

        $days = $records
            ->groupBy(fn (AttendanceRecord $record) => $record->session->local_date->toDateString())
            ->map(fn ($items, string $date) => [
                'date' => $date,
                'status' => $items->map(fn (AttendanceRecord $record) => $record->status->value)
                    ->sortBy(fn (string $status) => array_search($status, self::DAY_PRIORITY, true))
                    ->first(),
            ])
            ->sortKeys()
            ->values();

        return $this->ok([
            'month' => $month->format('Y-m'),
            'summary' => $this->queries->summary($records),
            'days' => $days,
            'sessions' => AttendanceRecordResource::collection($records)->resolve($request),
        ], meta: ['previous' => $this->queries->summary($previous)]);
    }

    /**
     * Students' attendance in the sessions you're part of on one local `date` (default: today), grouped
     * by session, with counts. Requires `attendance.view_students`.
     */
    public function students(AttendanceDayRequest $request): JsonResponse
    {
        $organization = $this->organization($request);
        $date = $request->input('date') ?? CarbonImmutable::now($organization->timezone)->toDateString();
        $groups = $this->queries->hostedBy($organization->id, $this->actor($request)->id, $date);
        $records = $groups->flatMap(fn (array $group) => $group['records']);
        $present = $records->filter(fn (AttendanceRecord $record) => $record->status->attended() || ($record->status === AttendanceStatus::PendingReview && $record->first_join_at !== null));
        $expected = $records->reject(fn (AttendanceRecord $record) => $record->status === AttendanceStatus::Excused);

        return $this->ok(AttendanceRecordResource::collection($records), meta: [
            'date' => $date,
            'counts' => [
                'expected' => $expected->count(),
                'present' => $present->count(),
                'late' => $records->where('status', AttendanceStatus::Late)->count(),
                'absent' => $records->where('status', AttendanceStatus::Absent)->count(),
                'average_connected_minutes' => $present->isEmpty() ? null : (int) round($present->avg('connected_seconds') / 60),
            ],
        ]);
    }
}
