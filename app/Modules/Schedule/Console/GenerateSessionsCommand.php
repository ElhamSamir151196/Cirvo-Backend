<?php

namespace App\Modules\Schedule\Console;

use App\Modules\Organization\Enums\OrganizationStatus;
use App\Modules\Organization\Models\Organization;
use App\Modules\Schedule\Services\SessionGenerator;
use App\Shared\Tenancy\TenantContext;
use Illuminate\Console\Command;

/** Keeps every active organization's sessions generated for the coming window. Runs daily. */
final class GenerateSessionsCommand extends Command
{
    protected $signature = 'schedules:generate';

    protected $description = 'Generate scheduled sessions for the coming weeks in every active organization';

    public function handle(SessionGenerator $generator, TenantContext $tenant): int
    {
        $count = 0;

        Organization::query()->where('status', OrganizationStatus::Active)->each(function (Organization $organization) use ($generator, $tenant, &$count): void {
            $tenant->runAs($organization->id, fn () => $generator->syncAll());
            $count++;
        });

        $this->info("Sessions generated for {$count} organization(s).");

        return self::SUCCESS;
    }
}
