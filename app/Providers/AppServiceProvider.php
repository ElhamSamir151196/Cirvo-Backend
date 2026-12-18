<?php

namespace App\Providers;

use App\Models\PersonalAccessToken;
use App\Shared\Integrations\Sms\Contracts\SmsGateway;
use App\Shared\Integrations\Sms\SmsManager;
use App\Shared\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Laravel\Sanctum\Sanctum;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // One tenant context per request / queued job (scoped = reset between them).
        $this->app->scoped(TenantContext::class);

        // SMS: business code asks for SmsGateway; the provider comes from config('sms.default').
        $this->app->singleton(SmsManager::class, fn ($app) => new SmsManager($app));
        $this->app->bind(SmsGateway::class, fn ($app) => $app->make(SmsManager::class)->driver());
    }

    public function boot(): void
    {
        // Catch N+1 queries, silently-dropped attributes and typos in attribute names during development.
        Model::shouldBeStrict(! $this->app->isProduction());

        // Sanctum tokens use UUID keys like every other table.
        Sanctum::usePersonalAccessTokenModel(PersonalAccessToken::class);

        // Password policy for registration, reset and member creation (design: "At least 8 characters").
        Password::defaults(fn () => Password::min(8)->max(128));
    }
}
