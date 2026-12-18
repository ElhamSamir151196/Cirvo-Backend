<?php

namespace App\Modules\Organization\Providers;

use App\Modules\Organization\Http\Middleware\ResolveOrganization;
use App\Modules\Organization\Repositories\Contracts\OrganizationRepositoryInterface;
use App\Modules\Organization\Repositories\EloquentOrganizationRepository;
use App\Shared\Providers\ModuleServiceProvider;
use Illuminate\Routing\Router;

final class OrganizationServiceProvider extends ModuleServiceProvider
{
    /** @var array<class-string, class-string> */
    public array $bindings = [
        OrganizationRepositoryInterface::class => EloquentOrganizationRepository::class,
    ];

    protected function moduleName(): string
    {
        return 'Organization';
    }

    public function boot(): void
    {
        parent::boot();

        // Route::middleware(['auth:sanctum', 'organization'])
        $this->app->make(Router::class)->aliasMiddleware('organization', ResolveOrganization::class);
    }
}
