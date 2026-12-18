<?php

namespace App\Modules\Reports\Actions;

use App\Modules\Organization\Models\Organization;
use App\Modules\Reports\Mail\AttendanceReportMail;
use App\Modules\Reports\Models\ReportDelivery;
use App\Modules\Reports\Models\ReportSchedule;
use App\Modules\Reports\Services\ReportService;
use App\Modules\Reports\Support\NextRun;
use App\Modules\Reports\Support\Periods;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Throwable;

/**
 * Sends one due schedule (inside its tenant): the report of the PREVIOUS day / week / month, logged
 * as a delivery whether it worked or not, then moves `next_run_at` forward. A failed send isn't
 * retried in a loop: the next run sends the next period.
 */
final class SendScheduledReportAction
{
    public function __construct(private readonly ReportService $reports) {}

    public function execute(ReportSchedule $schedule): ReportDelivery
    {
        $organization = Organization::query()->findOrFail($schedule->organization_id);
        $today = CarbonImmutable::now($organization->timezone)->toDateString();
        [$from] = Periods::previous($schedule->frequency, $today);

        $report = $this->reports->attendance($organization->id, $schedule->frequency, $from, ['team' => $schedule->filters['team'] ?? null]);
        $status = 'sent';
        $error = null;

        try {
            Mail::to($schedule->recipients)
                ->locale($organization->locale ?? config('app.locale'))
                ->send(new AttendanceReportMail($organization->name, $report, $this->reports->csv($report)));
        } catch (Throwable $exception) {
            report($exception);
            $status = 'failed';
            $error = Str::limit($exception->getMessage(), 480);
        }

        $delivery = ReportDelivery::query()->create([
            'report_schedule_id' => $schedule->id,
            'period_from' => $report['from'],
            'period_to' => $report['to'],
            'recipients' => $schedule->recipients,
            'status' => $status,
            'error' => $error,
        ]);

        $schedule->forceFill([
            'last_sent_at' => $status === 'sent' ? now() : $schedule->last_sent_at,
            'next_run_at' => NextRun::after($schedule->frequency, CarbonImmutable::now(), $organization->timezone),
        ])->save();

        return $delivery;
    }
}
