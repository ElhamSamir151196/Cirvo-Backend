<?php

namespace App\Modules\Schedule\Http\Controllers\Api\V1;

use App\Modules\Organization\Http\Concerns\InteractsWithOrganization;
use App\Modules\Schedule\Actions\SaveScheduleAction;
use App\Modules\Schedule\Http\Requests\SaveScheduleRequest;
use App\Modules\Schedule\Http\Resources\ScheduleResource;
use App\Modules\Schedule\Models\Schedule;
use App\Shared\Http\Controllers\ApiController;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Schedule rules (recurring weekly or one-off). Every change regenerates the sessions that haven't
 * started; past sessions keep the policy they had. Requires `schedules.manage`.
 *
 * @tags Schedules
 */
final class ScheduleController extends ApiController
{
    use InteractsWithOrganization;

    public function __construct(private readonly SaveScheduleAction $schedules) {}

    /** All schedule rules with their participants. */
    public function index(): JsonResponse
    {
        $schedules = Schedule::query()->with('room')->orderBy('start_time')->orderBy('title')->get();
        Schedule::loadParticipants($schedules);

        return $this->ok(ScheduleResource::collection($schedules));
    }

    public function show(Schedule $schedule): JsonResponse
    {
        return $this->ok($this->resource($schedule));
    }

    /** Create a schedule ("New schedule" modal). Grace and minimum attendance default to the organization settings. */
    public function store(SaveScheduleRequest $request): JsonResponse
    {
        $schedule = $this->schedules->create($request->scheduleData(), $this->actor($request));

        return $this->created($this->resource($schedule), __('api.schedules.created'));
    }

    /** Replace a schedule (full form). Applies forward only. */
    public function update(SaveScheduleRequest $request, Schedule $schedule): JsonResponse
    {
        $schedule = $this->schedules->update($schedule, $request->scheduleData(), $this->actor($request));

        return $this->ok($this->resource($schedule), __('api.schedules.updated'));
    }

    /** Delete a schedule and its upcoming sessions; past sessions stay in reports. */
    public function destroy(Request $request, Schedule $schedule): JsonResponse
    {
        $this->schedules->delete($schedule, $this->actor($request));

        return $this->ok(null, __('api.schedules.deleted'));
    }

    private function resource(Schedule $schedule): ScheduleResource
    {
        $schedule->load('room');
        Schedule::loadParticipants(collect([$schedule]));

        return new ScheduleResource($schedule);
    }
}
