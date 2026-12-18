<?php

namespace App\Modules\Workspace\Providers;

use App\Shared\Providers\ModuleServiceProvider;

final class WorkspaceServiceProvider extends ModuleServiceProvider
{
    protected function moduleName(): string
    {
        return 'Workspace';
    }
}
