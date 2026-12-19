<?php

namespace App\Modules\Contact\Providers;

use App\Shared\Providers\ModuleServiceProvider;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;

final class ContactServiceProvider extends ModuleServiceProvider
{
    protected function moduleName(): string
    {
        return 'Contact';
    }

    public function boot(): void
    {
        // A public form: a person sends one or two messages, a spammer sends many.
        RateLimiter::for('contact', fn (Request $request) => [
            Limit::perMinute(3)->by('contact-minute:'.$request->ip()),
            Limit::perHour(10)->by('contact-hour:'.$request->ip()),
        ]);

        parent::boot();
    }
}
