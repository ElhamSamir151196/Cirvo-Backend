<?php

namespace App\Modules\Auth\Http\Controllers\Api\V1;

use App\Models\PersonalAccessToken;
use App\Models\User;
use App\Modules\Auth\Actions\LoginAction;
use App\Modules\Auth\Http\Requests\LoginRequest;
use App\Modules\Auth\Http\Resources\AccessTokenResource;
use App\Modules\Auth\Http\Resources\AuthUserResource;
use App\Shared\Http\Controllers\ApiController;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * @tags Auth
 */
final class AuthenticatedSessionController extends ApiController
{
    /**
     * Sign in with phone and password.
     *
     * Error codes: `invalid_credentials` (422), `organization_pending`, `organization_rejected`,
     * `organization_suspended`, `account_suspended` (403), `too_many_requests` (429).
     *
     * @unauthenticated
     */
    public function store(LoginRequest $request, LoginAction $action): JsonResponse
    {
        $issued = $action->execute($request->toDto());

        return $this->ok(new AccessTokenResource($issued), __('api.auth.signed_in'));
    }

    /** Current user with their organizations, roles and permissions. */
    public function show(Request $request): JsonResponse
    {
        return $this->ok(new AuthUserResource($request->user()));
    }

    /** Sign out this device (revokes the current token). */
    public function destroy(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $token = $user->currentAccessToken();

        if ($token instanceof PersonalAccessToken) {
            $token->delete();
        }

        return $this->ok(null, __('api.auth.signed_out'));
    }
}
