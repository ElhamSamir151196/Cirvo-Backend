<?php

namespace App\Modules\Reports\Providers;

use App\Modules\Reports\Console\SendScheduledReportsCommand;
use App\Shared\Providers\ModuleServiceProvider;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;

final class ReportsServiceProvider extends ModuleServiceProvider
{
    protected function moduleName(): string
    {
        return 'Reports';
    }

    public function boot(): void
    {
        parent::boot();

        // "Send now" sends real emails: enough for a retry or two, not for flooding inboxes.
        RateLimiter::for('report-send', fn (Request $request) => Limit::perHour(20)->by('report-send:'.$request->user()?->getAuthIdentifier()));

        if ($this->app->runningInConsole()) {
            $this->commands([SendScheduledReportsCommand::class]);
        }

        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            $schedule->command('reports:send')->everyFifteenMinutes()->withoutOverlapping()->onOneServer();
        });
    }
}
