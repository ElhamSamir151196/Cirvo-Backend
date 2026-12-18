<?php

namespace App\Modules\Schedule\Http\Controllers\Api\V1;

use App\Modules\Organization\Http\Concerns\InteractsWithOrganization;
use App\Modules\Schedule\Actions\ChangeSessionAction;
use App\Modules\Schedule\Http\Requests\CalendarRangeRequest;
use App\Modules\Schedule\Http\Requests\CancelSessionRequest;
use App\Modules\Schedule\Http\Resources\HolidayResource;
use App\Modules\Schedule\Http\Resources\ScheduledSessionResource;
use App\Modules\Schedule\Models\ScheduledSession;
use App\Modules\Schedule\Services\Calendar;
use App\Shared\Http\Controllers\ApiController;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The weekly calendar: generated sessions plus holidays.
 *
 * @tags Schedules
 */
final class CalendarController extends ApiController
{
    use InteractsWithOrganization;

    public function __construct(
        private readonly Calendar $calendar,
        private readonly ChangeSessionAction $sessions,
    ) {}

    /**
     * Sessions of everyone between `from` and `to` (local dates, max 62 days), filtered by
     * `audience` (everyone | mentors | students). `meta.holidays` lists the holidays in the range.
     * Requires `schedules.manage`.
     */
    public function index(CalendarRangeRequest $request): JsonResponse
    {
        $sessions = $this->calendar->sessions($this->organization($request)->id, $request->from(), $request->to(), $request->audience());

        return $this->ok(ScheduledSessionResource::collection($sessions), meta: [
            'holidays' => HolidayResource::collection($this->calendar->holidays($request->from(), $request->to()))->resolve($request),
        ]);
    }

    /** The signed-in member's sessions ("My schedule" / "My sessions"). Requires `schedules.view_own`. */
    public function mine(CalendarRangeRequest $request): JsonResponse
    {
        $sessions = $this->calendar->sessionsOf($this->actor($request)->id, $request->from(), $request->to());

        return $this->ok(ScheduledSessionResource::collection($sessions), meta: [
            'holidays' => HolidayResource::collection($this->calendar->holidays($request->from(), $request->to()))->resolve($request),
        ]);
    }

    /** Cancel one upcoming session (optional reason). Requires `schedules.manage`. */
    public function cancel(CancelSessionRequest $request, ScheduledSession $session): JsonResponse
    {
        $session = $this->sessions->cancel($session, $this->actor($request), $request->input('reason'));

        return $this->ok($this->resource($session), __('api.schedules.session_cancelled'));
    }

    /** Bring a cancelled upcoming session back. Requires `schedules.manage`. */
    public function restore(Request $request, ScheduledSession $session): JsonResponse
    {
        $session = $this->sessions->restore($session, $this->actor($request));

        return $this->ok($this->resource($session), __('api.schedules.session_restored'));
    }

    private function resource(ScheduledSession $session): ScheduledSessionResource
    {
        return new ScheduledSessionResource($session->load(['schedule', 'room'])->loadCount('members'));
    }
}
