<?php

namespace App\Modules\Attendance\Console;

use App\Modules\Attendance\Services\AttendanceService;
use App\Modules\Organization\Enums\OrganizationStatus;
use App\Modules\Organization\Models\Organization;
use App\Shared\Tenancy\TenantContext;
use Illuminate\Console\Command;

/**
 * Brings attendance of running and recently ended sessions up to date (heartbeats, disconnects) and
 * finalizes records once each session's verification window has passed. Safe to run any time.
 */
final class RecalculateAttendanceCommand extends Command
{
    protected $signature = 'attendance:recalculate';

    protected $description = 'Recalculate open attendance records and finalize ended sessions';

    public function handle(AttendanceService $attendance, TenantContext $tenant): int
    {
        Organization::query()->where('status', OrganizationStatus::Active)->each(function (Organization $organization) use ($attendance, $tenant): void {
            $tenant->runAs($organization->id, fn () => $attendance->refresh());
        });

        $this->info('Attendance recalculated.');

        return self::SUCCESS;
    }
}
