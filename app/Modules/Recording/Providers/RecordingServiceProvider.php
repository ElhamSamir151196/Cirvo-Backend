<?php

namespace App\Modules\Recording\Providers;

use App\Shared\Integrations\Drive\Contracts\DriveGateway;
use App\Shared\Integrations\Drive\DriveManager;
use App\Shared\Providers\ModuleServiceProvider;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;

final class RecordingServiceProvider extends ModuleServiceProvider
{
    protected function moduleName(): string
    {
        return 'Recording';
    }

    public function register(): void
    {
        parent::register();

        // Business code asks for DriveGateway; the provider comes from config('drive.default').
        $this->app->singleton(DriveManager::class, fn ($app) => new DriveManager($app));
        $this->app->bind(DriveGateway::class, fn ($app) => $app->make(DriveManager::class)->driver());
    }

    public function boot(): void
    {
        parent::boot();

        RateLimiter::for('recordings', fn (Request $request) => Limit::perMinute(120)->by('recordings:'.$request->user()?->getAuthIdentifier()));
    }
}
