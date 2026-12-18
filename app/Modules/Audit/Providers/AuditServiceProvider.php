<?php

namespace App\Modules\Audit\Providers;

use App\Shared\Providers\ModuleServiceProvider;

final class AuditServiceProvider extends ModuleServiceProvider
{
    protected function moduleName(): string
    {
        return 'Audit';
    }
}
