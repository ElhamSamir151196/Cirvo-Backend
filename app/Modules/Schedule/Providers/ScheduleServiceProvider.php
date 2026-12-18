<?php

namespace App\Modules\Schedule\Providers;

use App\Modules\Schedule\Console\GenerateSessionsCommand;
use App\Shared\Providers\ModuleServiceProvider;
use Illuminate\Console\Scheduling\Schedule;

final class ScheduleServiceProvider extends ModuleServiceProvider
{
    protected function moduleName(): string
    {
        return 'Schedule';
    }

    public function boot(): void
    {
        parent::boot();

        if ($this->app->runningInConsole()) {
            $this->commands([GenerateSessionsCommand::class]);
        }

        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            $schedule->command('schedules:generate')->dailyAt('00:15')->withoutOverlapping()->onOneServer();
        });
    }
}
