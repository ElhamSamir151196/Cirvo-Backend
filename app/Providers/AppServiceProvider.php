<?php

namespace App\Providers;

use App\Models\PersonalAccessToken;
use App\Shared\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\ServiceProvider;
use Laravel\Sanctum\Sanctum;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // One tenant context per request / queued job (scoped = reset between them).
        $this->app->scoped(TenantContext::class);
    }

    public function boot(): void
    {
        // Catch N+1 queries, silently-dropped attributes and typos in attribute names during development.
        Model::shouldBeStrict(! $this->app->isProduction());

        // Sanctum tokens use UUID keys like every other table.
        Sanctum::usePersonalAccessTokenModel(PersonalAccessToken::class);
    }
}
