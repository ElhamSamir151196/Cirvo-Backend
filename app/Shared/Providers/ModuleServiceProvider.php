<?php

namespace App\Shared\Providers;

use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

/**
 * Base provider every module extends (app/Modules/{Name}/Providers/{Name}ServiceProvider.php).
 *
 * A module declares:
 *  - $bindings      interface => implementation (repositories, integrations)
 *  - routes file    app/Modules/{Name}/Routes/api.php, mounted under /api/v1
 *  - policies       in its own boot() via Gate::policy() when needed
 *
 * Modules are discovered automatically by ModulesServiceProvider.
 */
abstract class ModuleServiceProvider extends ServiceProvider
{
    /** Module folder name, e.g. "System". */
    abstract protected function moduleName(): string;

    public function boot(): void
    {
        $this->loadApiRoutes();
    }

    protected function modulePath(string $path = ''): string
    {
        return app_path('Modules/'.$this->moduleName().($path !== '' ? '/'.$path : ''));
    }

    protected function loadApiRoutes(): void
    {
        $routes = $this->modulePath('Routes/api.php');

        if ($this->app->routesAreCached() || ! file_exists($routes)) {
            return;
        }

        Route::prefix('api/v1')
            ->middleware('api')
            ->as('api.v1.')
            ->group($routes);
    }
}
