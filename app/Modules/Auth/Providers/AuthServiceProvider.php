<?php

namespace App\Modules\Auth\Providers;

use App\Shared\Providers\ModuleServiceProvider;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;

final class AuthServiceProvider extends ModuleServiceProvider
{
    protected function moduleName(): string
    {
        return 'Auth';
    }

    public function boot(): void
    {
        parent::boot();
        $this->configureRateLimiting();
    }

    /**
     * Brute-force protection (SRS §4.1 / §4.2). Limits are per phone AND per IP,
     * so one attacker can't try many passwords on one account or many accounts from one machine.
     */
    private function configureRateLimiting(): void
    {
        $phoneKey = fn (Request $request): string => preg_replace('/\D+/', '', (string) $request->input('phone')) ?: 'none';

        RateLimiter::for('auth-login', fn (Request $request) => [
            Limit::perMinute(5)->by('login-phone:'.$phoneKey($request)),
            Limit::perMinute(30)->by('login-ip:'.$request->ip()),
        ]);

        RateLimiter::for('auth-password', fn (Request $request) => Limit::perMinute(5)->by('password-user:'.$request->user()?->getAuthIdentifier()));

        RateLimiter::for('auth-register', fn (Request $request) => [
            Limit::perHour(10)->by('register-ip:'.$request->ip()),
        ]);

        RateLimiter::for('auth-otp', fn (Request $request) => [
            Limit::perDay(10)->by('otp-phone:'.$phoneKey($request)),
            Limit::perHour(30)->by('otp-ip:'.$request->ip()),
        ]);

        RateLimiter::for('auth-otp-verify', fn (Request $request) => [
            Limit::perMinute(10)->by('otp-verify-ip:'.$request->ip()),
            Limit::perHour(20)->by('otp-verify-phone:'.$phoneKey($request)),
        ]);
    }
}
