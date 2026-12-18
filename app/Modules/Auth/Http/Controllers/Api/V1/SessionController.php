<?php

namespace App\Modules\Auth\Http\Controllers\Api\V1;

use App\Models\PersonalAccessToken;
use App\Models\User;
use App\Modules\Auth\Actions\RevokeSessionAction;
use App\Modules\Auth\Http\Resources\SessionResource;
use App\Shared\Http\Controllers\ApiController;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Active sessions (one per signed-in device) and remote sign-out (SRS §4.1 "session revocation").
 *
 * @tags Auth
 */
final class SessionController extends ApiController
{
    /** List my signed-in devices. */
    public function index(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $sessions = $user->tokens()
            ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))
            ->orderByDesc('last_used_at')
            ->orderByDesc('created_at')
            ->get();

        return $this->ok(SessionResource::collection($sessions));
    }

    /** Sign out one device. */
    public function destroy(Request $request, string $session, RevokeSessionAction $action): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $action->execute($user, $session);

        return $this->ok(null, __('api.auth.session_revoked'));
    }

    /** Sign out every device except this one. */
    public function destroyOthers(Request $request, RevokeSessionAction $action): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $current = $user->currentAccessToken();

        $count = $action->revokeOthers($user, $current instanceof PersonalAccessToken ? $current->id : null);

        return $this->ok(['revoked' => $count], __('api.auth.sessions_revoked'));
    }
}
