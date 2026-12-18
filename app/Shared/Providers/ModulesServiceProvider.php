<?php

namespace App\Shared\Providers;

use Illuminate\Support\ServiceProvider;

/**
 * Discovers and registers every module provider:
 * app/Modules/{Name}/Providers/{Name}ServiceProvider.php
 *
 * Adding a module = creating its folder + provider. No manual registration needed.
 */
final class ModulesServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        foreach (glob(app_path('Modules/*/Providers/*ServiceProvider.php')) ?: [] as $file) {
            $module = basename(dirname($file, 2));
            $class = 'App\\Modules\\'.$module.'\\Providers\\'.basename($file, '.php');

            if (class_exists($class)) {
                $this->app->register($class);
            }
        }
    }
}
