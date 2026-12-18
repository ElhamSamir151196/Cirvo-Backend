<?php

namespace App\Modules\World\Providers;

use App\Modules\World\Http\Middleware\AuthenticateWorldService;
use App\Shared\Providers\ModuleServiceProvider;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\RateLimiter;

final class WorldServiceProvider extends ModuleServiceProvider
{
    /** Tickets a member may ask for per minute (each reconnect needs one). */
    public const TICKETS_PER_MINUTE = 20;

    protected function moduleName(): string
    {
        return 'World';
    }

    public function boot(): void
    {
        $this->app->make(Router::class)->aliasMiddleware('world.service', AuthenticateWorldService::class);

        parent::boot();

        RateLimiter::for('world-ticket', fn (Request $request) => Limit::perMinute(self::TICKETS_PER_MINUTE)->by($request->user()?->id ?: $request->ip()));
    }
}
