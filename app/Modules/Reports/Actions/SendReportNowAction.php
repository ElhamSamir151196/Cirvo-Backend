<?php

namespace App\Modules\Reports\Actions;

use App\Models\User;
use App\Modules\Audit\Enums\AuditAction;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Reports\Models\ReportDelivery;
use App\Modules\Reports\Models\ReportSchedule;

/** "Send now" on an email schedule (audited): same report and recipients, the next run stays as planned. */
final class SendReportNowAction
{
    public function __construct(private readonly SendScheduledReportAction $send, private readonly AuditLogger $audit) {}

    public function execute(ReportSchedule $schedule, User $actor): ReportDelivery
    {
        $delivery = $this->send->execute($schedule, keepNextRun: true);

        $this->audit->record(AuditAction::ReportSentNow, $schedule, $schedule->frequency->value, after: [
            'status' => $delivery->status,
            'recipients' => $delivery->recipients,
        ], actor: $actor);

        return $delivery;
    }
}
