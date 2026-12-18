<?php

namespace App\Modules\SuperAdmin\Providers;

use App\Modules\SuperAdmin\Console\CreateSuperAdminCommand;
use App\Modules\SuperAdmin\Http\Middleware\EnsureSuperAdmin;
use App\Shared\Providers\ModuleServiceProvider;
use Illuminate\Routing\Router;

final class SuperAdminServiceProvider extends ModuleServiceProvider
{
    protected function moduleName(): string
    {
        return 'SuperAdmin';
    }

    public function boot(): void
    {
        parent::boot();

        $this->app->make(Router::class)->aliasMiddleware('super_admin', EnsureSuperAdmin::class);

        if ($this->app->runningInConsole()) {
            $this->commands([CreateSuperAdminCommand::class]);
        }
    }
}
