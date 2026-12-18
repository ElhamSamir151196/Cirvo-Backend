<?php

namespace App\Modules\Reports\Http\Controllers\Api\V1;

use App\Modules\Organization\Enums\Permission;
use App\Modules\Organization\Http\Concerns\InteractsWithOrganization;
use App\Modules\Reports\Services\DashboardService;
use App\Shared\Http\Controllers\ApiController;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Home screens.
 *
 * @tags Dashboard
 */
final class DashboardController extends ApiController
{
    use InteractsWithOrganization;

    public function __construct(private readonly DashboardService $dashboard) {}

    /**
     * Admin overview of one local `date` (default today), optionally for one `team` (slug): expected,
     * present now, counts per status (and the day before's for the trend), late and absent members with
     * their phone (with `members.view`), records needing review, punctuality of the last 14 days, who is
     * in the office now and teams compared this week. Requires `attendance.adjust`.
     */
    public function overview(Request $request): JsonResponse
    {
        $request->validate(['date' => ['sometimes', 'date_format:Y-m-d'], 'team' => ['sometimes', 'nullable', 'string', 'max:120']]);
        $organization = $this->organization($request);

        return $this->ok($this->dashboard->overview(
            $organization,
            $request->input('date') ?? CarbonImmutable::now($organization->timezone)->toDateString(),
            $request->input('team'),
            $request->user()->can(Permission::MembersView->value),
            $request,
        ));
    }

    /**
     * "My day": next session (with its mentors), today's sessions, this month's numbers (attendance and
     * punctuality rates, lateness, connected vs scheduled) and sessions left this week. With
     * `attendance.view_students`, `students` adds the mentor's students today and who needs a
     * follow-up. Requires `attendance.view_own`.
     */
    public function me(Request $request): JsonResponse
    {
        return $this->ok($this->dashboard->personal(
            $this->organization($request),
            $this->actor($request),
            $request->user()->can(Permission::AttendanceViewStudents->value),
            $request,
        ));
    }
}
