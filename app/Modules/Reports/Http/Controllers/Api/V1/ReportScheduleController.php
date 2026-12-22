<?php

namespace App\Modules\Reports\Http\Controllers\Api\V1;

use App\Modules\Organization\Http\Concerns\InteractsWithOrganization;
use App\Modules\Reports\Actions\ManageReportScheduleAction;
use App\Modules\Reports\Actions\SendReportNowAction;
use App\Modules\Reports\Enums\ReportPeriod;
use App\Modules\Reports\Http\Requests\ReportScheduleRequest;
use App\Modules\Reports\Models\ReportDelivery;
use App\Modules\Reports\Models\ReportSchedule;
use App\Shared\Http\Controllers\ApiController;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * "Email schedule": scheduled report emails and their delivery log.
 *
 * @tags Reports
 */
final class ReportScheduleController extends ApiController
{
    use InteractsWithOrganization;

    public function __construct(private readonly ManageReportScheduleAction $schedules) {}

    /** Schedules with their next run, and the last 20 deliveries in `meta.deliveries`. Requires `reports.export`. */
    public function index(): JsonResponse
    {
        $deliveries = ReportDelivery::query()->latest('created_at')->limit(20)->get();

        return $this->ok(
            ReportSchedule::query()->oldest()->get()->map(fn (ReportSchedule $schedule) => $this->present($schedule))->values(),
            meta: ['deliveries' => $deliveries->map(fn (ReportDelivery $delivery) => $this->presentDelivery($delivery))->values()],
        );
    }

    /**
     * Send the report of the previous day / week / month (`frequency`) to `recipients` (a list or one
     * comma-separated string, up to 10), at 07:00 local time. Requires `reports.export`.
     */
    public function store(ReportScheduleRequest $request): JsonResponse
    {
        $schedule = $this->schedules->create(
            $this->organization($request),
            ReportPeriod::from((string) $request->input('frequency')),
            $request->input('recipients'),
            $request->input('team'),
            $this->actor($request),
        );

        return $this->created($this->present($schedule), __('api.reports.scheduled'));
    }

    /**
     * Send a schedule's report (the previous day / week / month) right away; its next run doesn't change.
     * Returns the logged delivery: check `status` (`sent` or `failed`, with `error`). Requires `reports.export`.
     */
    public function send(Request $request, ReportSchedule $schedule, SendReportNowAction $send): JsonResponse
    {
        $delivery = $send->execute($schedule, $this->actor($request));

        return $this->ok($this->presentDelivery($delivery), __($delivery->status === 'sent' ? 'api.reports.sent_now' : 'api.reports.send_failed'));
    }

    /** Stop a schedule (its delivery log stays). Requires `reports.export`. */
    public function destroy(Request $request, ReportSchedule $schedule): JsonResponse
    {
        $this->schedules->delete($schedule, $this->actor($request));

        return $this->ok(null, __('api.reports.unscheduled'));
    }

    /**
     * @return array<string, mixed>
     */
    private function presentDelivery(ReportDelivery $delivery): array
    {
        return [
            'id' => $delivery->id,
            'schedule_id' => $delivery->report_schedule_id,
            'from' => $delivery->period_from->toDateString(),
            'to' => $delivery->period_to->toDateString(),
            'recipients' => $delivery->recipients,
            'status' => $delivery->status,
            'error' => $delivery->error,
            'created_at' => $delivery->created_at->toIso8601String(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function present(ReportSchedule $schedule): array
    {
        return [
            'id' => $schedule->id,
            'frequency' => $schedule->frequency->value,
            'recipients' => $schedule->recipients,
            'team' => $schedule->filters['team'] ?? null,
            'next_run_at' => $schedule->next_run_at->toIso8601ZuluString(),
            'last_sent_at' => $schedule->last_sent_at?->toIso8601ZuluString(),
        ];
    }
}
