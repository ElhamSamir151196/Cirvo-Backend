<?php

namespace App\Modules\Auth\Actions;

use App\Models\User;
use Illuminate\Database\Eloquent\ModelNotFoundException;

/** Signs a device out (deletes its access token). A user can only revoke their own sessions. */
final class RevokeSessionAction
{
    public function execute(User $user, string $tokenId): void
    {
        $deleted = $user->tokens()->whereKey($tokenId)->delete();

        if ($deleted === 0) {
            throw new ModelNotFoundException;
        }
    }

    /** "Sign out all other devices". Returns how many sessions were revoked. */
    public function revokeOthers(User $user, ?string $currentTokenId): int
    {
        return $user->tokens()
            ->when($currentTokenId !== null, fn ($q) => $q->whereKeyNot($currentTokenId))
            ->delete();
    }
}
