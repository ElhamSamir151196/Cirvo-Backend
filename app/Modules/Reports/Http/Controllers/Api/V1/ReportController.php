<?php

namespace App\Modules\Reports\Http\Controllers\Api\V1;

use App\Modules\Organization\Enums\Permission;
use App\Modules\Organization\Http\Concerns\InteractsWithOrganization;
use App\Modules\Reports\Http\Requests\ReportRequest;
use App\Modules\Reports\Services\ReportService;
use App\Shared\Http\Controllers\ApiController;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Attendance reports.
 *
 * @tags Reports
 */
final class ReportController extends ApiController
{
    use InteractsWithOrganization;

    public function __construct(private readonly ReportService $reports) {}

    /**
     * The `period` (daily | weekly | monthly, default weekly) containing `date` (default today):
     * `totals`, a row per member and the chart `series` leading up to it. Filters: `team` (slug),
     * `role`, `member`. Only finished sessions count. Members without `attendance.adjust` (mentors)
     * see the students of their own sessions only. Requires `reports.view`.
     */
    public function attendance(ReportRequest $request): JsonResponse
    {
        return $this->ok($this->report($request));
    }

    /** The same report as CSV, one line per member. Requires `reports.export`. */
    public function export(ReportRequest $request): StreamedResponse
    {
        $report = $this->report($request);
        $csv = $this->reports->csv($report);

        return response()->streamDownload(function () use ($csv): void {
            echo $csv;
        }, "attendance-{$report['period']}-{$report['from']}.csv", ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * @return array<string, mixed>
     */
    private function report(ReportRequest $request): array
    {
        $organization = $this->organization($request);
        $filters = $request->only(['team', 'role', 'member']);

        if (! $request->user()->can(Permission::AttendanceAdjust->value)) {
            $filters['hosted_by'] = $this->actor($request)->id;
        }

        return $this->reports->attendance(
            $organization->id,
            $request->period(),
            $request->input('date') ?? CarbonImmutable::now($organization->timezone)->toDateString(),
            $filters,
        );
    }
}
