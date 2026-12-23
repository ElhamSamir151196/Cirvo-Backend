<?php

namespace App\Modules\Member\Providers;

use App\Modules\Member\Policies\MemberPolicy;
use App\Modules\Organization\Models\OrganizationMember;
use App\Shared\Providers\ModuleServiceProvider;
use App\Shared\Tenancy\TenantContext;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;

final class MemberServiceProvider extends ModuleServiceProvider
{
    protected function moduleName(): string
    {
        return 'Member';
    }

    public function boot(): void
    {
        Gate::policy(OrganizationMember::class, MemberPolicy::class);

        // {member} = membership id, resolved ONLY inside the current organization (404 otherwise).
        Route::bind('member', fn (string $value) => OrganizationMember::query()
            ->with(['user', 'team', 'organization'])
            ->where('organization_id', app(TenantContext::class)->id())
            ->whereKey($value)
            ->firstOrFail());

        // Invitation links are secret tokens: limit guessing and SMS abuse.
        RateLimiter::for('invitation-link', fn (Request $request) => Limit::perMinute(30)->by('invite-link:'.$request->ip()));
        RateLimiter::for('invitation-accept', fn (Request $request) => [
            Limit::perMinute(10)->by('invite-accept-ip:'.$request->ip()),
            Limit::perHour(10)->by('invite-accept-token:'.$request->route('token')),
        ]);
        // Enough to add a few classes one by one.
        RateLimiter::for('member-create', fn (Request $request) => Limit::perHour(200)->by('member-create:'.$request->user()?->getAuthIdentifier()));
        RateLimiter::for('member-invites', fn (Request $request) => Limit::perHour(30)->by('member-invites:'.$request->user()?->getAuthIdentifier()));

        parent::boot();
    }
}
