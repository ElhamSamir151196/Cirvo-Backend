<?php

namespace App\Modules\Auth\Actions;

use App\Models\PersonalAccessToken;
use App\Models\User;
use App\Modules\Auth\DTOs\IssuedToken;
use App\Modules\Auth\DTOs\LoginData;
use App\Modules\Auth\Exceptions\AccountSuspended;
use App\Modules\Auth\Exceptions\InvalidCredentials;
use App\Modules\Auth\Exceptions\OrganizationNotActive;
use App\Modules\Organization\Enums\OrganizationStatus;
use App\Modules\Organization\Models\OrganizationMember;
use Illuminate\Contracts\Hashing\Hasher;

/**
 * Phone + password sign-in (SRS §4.1). Issues one Sanctum token per device.
 *
 * Order of checks matters for security:
 *  1. password is verified first (also for unknown phones, against a dummy hash, so response time
 *     doesn't reveal whether a number exists);
 *  2. only after a correct password do we tell the user WHY they can't enter
 *     (company pending / rejected / suspended, account suspended).
 * Brute force is limited by the "auth-login" rate limiter on the route.
 */
final class LoginAction
{
    private const DUMMY_HASH = '$2y$12$iCnpBHGvSS7BNelyVivXOOogPQCgx5hmeWTnBAWuoNlWfFY/tFzDq';

    public function __construct(private readonly Hasher $hasher) {}

    public function execute(LoginData $data): IssuedToken
    {
        $user = User::query()->where('phone', $data->phone)->first();

        if ($user === null) {
            $this->hasher->check($data->password, self::DUMMY_HASH);

            throw new InvalidCredentials;
        }

        if (! $this->hasher->check($data->password, $user->password)) {
            throw new InvalidCredentials;
        }

        if (! $user->isActive()) {
            throw new AccountSuspended;
        }

        if (! $user->isSuperAdmin()) {
            $this->ensureHasAccessibleOrganization($user);
        }

        $expiresAt = now()->addDays((int) config('auth.token_ttl_days', 30));
        $newToken = $user->createToken($data->deviceName, ['*'], $expiresAt);

        /** @var PersonalAccessToken $accessToken */
        $accessToken = $newToken->accessToken;
        $accessToken->forceFill([
            'ip_address' => $data->ipAddress,
            'user_agent' => $data->userAgent !== null ? mb_substr($data->userAgent, 0, 500) : null,
        ])->save();

        $user->forceFill(['last_login_at' => now()])->save();

        return new IssuedToken($user, $newToken->plainTextToken, $accessToken);
    }

    /**
     * A member may enter when at least one membership is active in an active organization.
     * Otherwise explain the most relevant reason.
     */
    private function ensureHasAccessibleOrganization(User $user): void
    {
        $memberships = $user->memberships()->with('organization')->get();

        if ($memberships->isEmpty()) {
            throw new InvalidCredentials;
        }

        $accessible = $memberships->first(
            fn (OrganizationMember $m) => $m->isActive() && $m->organization->isActive()
        );

        if ($accessible !== null) {
            return;
        }

        foreach ([OrganizationStatus::Pending, OrganizationStatus::Rejected, OrganizationStatus::Suspended] as $status) {
            $blocked = $memberships->first(fn (OrganizationMember $m) => $m->organization->status === $status);

            if ($blocked !== null) {
                throw new OrganizationNotActive($status, $blocked->organization->name);
            }
        }

        throw new AccountSuspended;
    }
}
