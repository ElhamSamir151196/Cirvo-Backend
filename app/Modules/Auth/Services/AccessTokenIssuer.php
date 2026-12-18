<?php

namespace App\Modules\Auth\Services;

use App\Models\PersonalAccessToken;
use App\Models\User;
use App\Modules\Auth\DTOs\IssuedToken;

/**
 * Creates a per-device Sanctum token (expires after auth.token_ttl_days) and records where it was issued.
 * Used by every flow that signs a user in: login, accepting an invitation.
 */
final class AccessTokenIssuer
{
    public function issue(User $user, string $deviceName, ?string $ipAddress, ?string $userAgent): IssuedToken
    {
        $expiresAt = now()->addDays((int) config('auth.token_ttl_days', 30));
        $newToken = $user->createToken($deviceName, ['*'], $expiresAt);

        /** @var PersonalAccessToken $accessToken */
        $accessToken = $newToken->accessToken;
        $accessToken->forceFill([
            'ip_address' => $ipAddress,
            'user_agent' => $userAgent !== null ? mb_substr($userAgent, 0, 500) : null,
        ])->save();

        $user->forceFill(['last_login_at' => now()])->save();

        return new IssuedToken($user, $newToken->plainTextToken, $accessToken);
    }
}
