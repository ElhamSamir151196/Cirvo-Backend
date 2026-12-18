<?php

namespace App\Modules\Reports\Providers;

use App\Modules\Reports\Console\SendScheduledReportsCommand;
use App\Shared\Providers\ModuleServiceProvider;
use Illuminate\Console\Scheduling\Schedule;

final class ReportsServiceProvider extends ModuleServiceProvider
{
    protected function moduleName(): string
    {
        return 'Reports';
    }

    public function boot(): void
    {
        parent::boot();

        if ($this->app->runningInConsole()) {
            $this->commands([SendScheduledReportsCommand::class]);
        }

        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            $schedule->command('reports:send')->everyFifteenMinutes()->withoutOverlapping()->onOneServer();
        });
    }
}
