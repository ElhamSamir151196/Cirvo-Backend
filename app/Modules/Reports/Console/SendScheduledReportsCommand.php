<?php

namespace App\Modules\Reports\Console;

use App\Modules\Reports\Actions\SendScheduledReportAction;
use App\Modules\Reports\Models\ReportSchedule;
use App\Shared\Tenancy\TenantContext;
use Illuminate\Console\Command;

/** Sends every scheduled report that is due (each inside its own organization). */
final class SendScheduledReportsCommand extends Command
{
    protected $signature = 'reports:send';

    protected $description = 'Send scheduled attendance reports that are due';

    public function handle(SendScheduledReportAction $send, TenantContext $tenant): int
    {
        $due = ReportSchedule::query()->withoutGlobalScopes()->where('next_run_at', '<=', now())->get();

        foreach ($due as $schedule) {
            $tenant->runAs($schedule->organization_id, fn () => $send->execute($schedule));
        }

        $this->info("Sent {$due->count()} report(s).");

        return self::SUCCESS;
    }
}
