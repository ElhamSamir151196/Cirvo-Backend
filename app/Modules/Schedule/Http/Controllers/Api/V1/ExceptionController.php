<?php

namespace App\Modules\Schedule\Http\Controllers\Api\V1;

use App\Modules\Organization\Http\Concerns\InteractsWithOrganization;
use App\Modules\Schedule\Actions\ManageCalendarAction;
use App\Modules\Schedule\Enums\AbsenceType;
use App\Modules\Schedule\Http\Requests\SaveAbsenceRequest;
use App\Modules\Schedule\Http\Requests\SaveHolidayRequest;
use App\Modules\Schedule\Http\Resources\AbsenceResource;
use App\Modules\Schedule\Http\Resources\HolidayResource;
use App\Modules\Schedule\Models\Absence;
use App\Modules\Schedule\Models\Holiday;
use App\Shared\Http\Controllers\ApiController;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Schedule exceptions: holidays (no sessions) and approved absences / leave (excused sessions).
 * Requires `schedules.manage`.
 *
 * @tags Schedules
 */
final class ExceptionController extends ApiController
{
    use InteractsWithOrganization;

    public function __construct(private readonly ManageCalendarAction $calendar) {}

    /** Holidays from today on (or all with `?all=1`). */
    public function holidays(Request $request): JsonResponse
    {
        $holidays = Holiday::query()
            ->unless($request->boolean('all'), fn ($query) => $query->where('date', '>=', now()->subDays(1)->toDateString()))
            ->orderBy('date')
            ->get();

        return $this->ok(HolidayResource::collection($holidays));
    }

    /** Add a holiday: its upcoming sessions are removed. */
    public function storeHoliday(SaveHolidayRequest $request): JsonResponse
    {
        $holiday = $this->calendar->addHoliday($request->string('date')->value(), $request->string('name')->value(), $this->actor($request));

        return $this->created(new HolidayResource($holiday), __('api.schedules.holiday_added'));
    }

    /** Remove a holiday: its sessions come back. */
    public function destroyHoliday(Request $request, Holiday $holiday): JsonResponse
    {
        $this->calendar->removeHoliday($holiday, $this->actor($request));

        return $this->ok(null, __('api.schedules.holiday_removed'));
    }

    /** Absences that end today or later (or all with `?all=1`), newest first. */
    public function absences(Request $request): JsonResponse
    {
        $absences = Absence::query()
            ->with(['user', 'approver'])
            ->unless($request->boolean('all'), fn ($query) => $query->where('ends_on', '>=', now()->subDays(1)->toDateString()))
            ->orderByDesc('starts_on')
            ->get();

        return $this->ok(AbsenceResource::collection($absences));
    }

    /** Record approved leave / absence: the member's sessions in the range become excused. */
    public function storeAbsence(SaveAbsenceRequest $request): JsonResponse
    {
        $absence = $this->calendar->addAbsence(
            $request->string('user_id')->value(),
            AbsenceType::from($request->string('type')->value()),
            $request->string('starts_on')->value(),
            $request->string('ends_on')->value(),
            $request->input('reason'),
            $this->actor($request),
        );

        return $this->created(new AbsenceResource($absence->load(['user', 'approver'])), __('api.schedules.absence_added'));
    }

    public function destroyAbsence(Request $request, Absence $absence): JsonResponse
    {
        $this->calendar->removeAbsence($absence, $this->actor($request));

        return $this->ok(null, __('api.schedules.absence_removed'));
    }
}
