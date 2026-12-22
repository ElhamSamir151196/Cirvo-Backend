<?php

namespace App\Modules\AccessLink\Providers;

use App\Modules\AccessLink\Models\AccessLink;
use App\Modules\AccessLink\Services\GuestAccess;
use App\Shared\Providers\ModuleServiceProvider;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;

final class AccessLinkServiceProvider extends ModuleServiceProvider
{
    protected function moduleName(): string
    {
        return 'AccessLink';
    }

    public function boot(): void
    {
        // Links are secret tokens: limit guessing, guest floods and sign-in attempts.
        RateLimiter::for('link-preview', fn (Request $request) => Limit::perMinute(30)->by('link-preview:'.$request->ip()));
        RateLimiter::for('guest-join', fn (Request $request) => [
            Limit::perMinute(10)->by('guest-join-ip:'.$request->ip()),
            Limit::perMinute(60)->by('guest-join-link:'.$request->route('token')),
        ]);
        // Per guest, so several guests behind one address don't block each other; the address cap stops token guessing.
        RateLimiter::for('guest-session', fn (Request $request) => [
            Limit::perMinute(120)->by('guest-session:'.AccessLink::hashToken((string) $request->header(GuestAccess::HEADER, ''))),
            Limit::perMinute(600)->by('guest-session-ip:'.$request->ip()),
        ]);
        RateLimiter::for('passwordless-consume', fn (Request $request) => Limit::perMinute(10)->by('passwordless:'.$request->ip()));
        RateLimiter::for('link-create', fn (Request $request) => Limit::perHour(60)->by('link-create:'.$request->user()?->getAuthIdentifier()));

        parent::boot();
    }
}
