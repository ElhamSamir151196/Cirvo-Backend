<?php

use App\Providers\AppServiceProvider;
use App\Providers\TelescopeServiceProvider;
use App\Shared\Providers\ModulesServiceProvider;

return [
    AppServiceProvider::class,
    TelescopeServiceProvider::class,
    ModulesServiceProvider::class,
];
