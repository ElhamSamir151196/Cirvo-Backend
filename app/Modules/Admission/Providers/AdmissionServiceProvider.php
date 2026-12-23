<?php

namespace App\Modules\Admission\Providers;

use App\Shared\Providers\ModuleServiceProvider;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;

final class AdmissionServiceProvider extends ModuleServiceProvider
{
    protected function moduleName(): string
    {
        return 'Admission';
    }

    public function boot(): void
    {
        parent::boot();

        RateLimiter::for('entry-requests', fn (Request $request) => Limit::perMinute(10)->by('entry-requests:'.$request->user()?->getAuthIdentifier()));
    }
}
