<?php

namespace App\Modules\Media\Providers;

use App\Shared\Integrations\Media\Contracts\MediaGateway;
use App\Shared\Integrations\Media\MediaManager;
use App\Shared\Providers\ModuleServiceProvider;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;

final class MediaServiceProvider extends ModuleServiceProvider
{
    /** Join tokens a member may ask for per minute (one per conversation they walk into). */
    public const TOKENS_PER_MINUTE = 60;

    protected function moduleName(): string
    {
        return 'Media';
    }

    public function register(): void
    {
        parent::register();

        // Business code asks for MediaGateway; the provider comes from config('media.default').
        $this->app->singleton(MediaManager::class, fn ($app) => new MediaManager($app));
        $this->app->bind(MediaGateway::class, fn ($app) => $app->make(MediaManager::class)->driver());
    }

    public function boot(): void
    {
        parent::boot();

        RateLimiter::for('media-token', fn (Request $request) => Limit::perMinute(self::TOKENS_PER_MINUTE)->by($request->user()?->id ?: $request->ip()));
    }
}
