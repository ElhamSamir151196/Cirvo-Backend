<?php

namespace App\Modules\System\Providers;

use App\Shared\Providers\ModuleServiceProvider;

final class SystemServiceProvider extends ModuleServiceProvider
{
    protected function moduleName(): string
    {
        return 'System';
    }
}
