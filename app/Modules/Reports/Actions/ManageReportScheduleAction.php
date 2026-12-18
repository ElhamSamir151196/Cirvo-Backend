<?php

namespace App\Modules\Reports\Actions;

use App\Models\User;
use App\Modules\Audit\Enums\AuditAction;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Organization\Models\Organization;
use App\Modules\Reports\Enums\ReportPeriod;
use App\Modules\Reports\Models\ReportSchedule;
use App\Modules\Reports\Support\NextRun;
use Carbon\CarbonImmutable;

/** Create and remove "Email schedule"s (audited). */
final class ManageReportScheduleAction
{
    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * @param  array<int, string>  $recipients
     */
    public function create(Organization $organization, ReportPeriod $frequency, array $recipients, ?string $team, User $actor): ReportSchedule
    {
        $schedule = ReportSchedule::query()->create([
            'frequency' => $frequency,
            'recipients' => array_values(array_unique(array_map('mb_strtolower', $recipients))),
            'filters' => $team === null ? null : ['team' => $team],
            'next_run_at' => NextRun::after($frequency, CarbonImmutable::now(), $organization->timezone),
            'created_by' => $actor->id,
        ]);

        $this->audit->record(AuditAction::ReportScheduleCreated, $schedule, $frequency->value, after: [
            'frequency' => $frequency->value,
            'recipients' => $schedule->recipients,
        ], actor: $actor);

        return $schedule;
    }

    public function delete(ReportSchedule $schedule, User $actor): void
    {
        $this->audit->record(AuditAction::ReportScheduleDeleted, $schedule, $schedule->frequency->value, before: [
            'frequency' => $schedule->frequency->value,
            'recipients' => $schedule->recipients,
        ], actor: $actor);

        $schedule->delete();
    }
}
