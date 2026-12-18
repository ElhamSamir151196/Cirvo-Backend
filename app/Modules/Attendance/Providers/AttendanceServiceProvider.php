<?php

namespace App\Modules\Attendance\Providers;

use App\Modules\Attendance\Console\RecalculateAttendanceCommand;
use App\Shared\Providers\ModuleServiceProvider;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;

final class AttendanceServiceProvider extends ModuleServiceProvider
{
    protected function moduleName(): string
    {
        return 'Attendance';
    }

    public function boot(): void
    {
        parent::boot();

        // A heartbeat every 30 s per tab leaves plenty of room; a flood is cut off per user.
        RateLimiter::for('presence', fn (Request $request) => Limit::perMinute(60)->by('presence:'.$request->user()?->getAuthIdentifier()));

        if ($this->app->runningInConsole()) {
            $this->commands([RecalculateAttendanceCommand::class]);
        }

        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            $schedule->command('attendance:recalculate')->everyFiveMinutes()->withoutOverlapping()->onOneServer();
        });
    }
}
