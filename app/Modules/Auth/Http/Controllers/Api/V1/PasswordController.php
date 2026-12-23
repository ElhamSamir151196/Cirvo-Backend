<?php

namespace App\Modules\Auth\Http\Controllers\Api\V1;

use App\Models\PersonalAccessToken;
use App\Models\User;
use App\Modules\Auth\Actions\ChangePasswordAction;
use App\Modules\Auth\Http\Requests\ChangePasswordRequest;
use App\Shared\Http\Controllers\ApiController;
use Illuminate\Http\JsonResponse;

/**
 * @tags Auth
 */
final class PasswordController extends ApiController
{
    /**
     * Change my password: `current_password`, `password`, `password_confirmation`. Every other device is
     * signed out. Accounts made by an admin (`must_change_password` in `/auth/me`) are offered this when they sign in.
     */
    public function update(ChangePasswordRequest $request, ChangePasswordAction $action): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $current = $user->currentAccessToken();
        $revoked = $action->execute($user, $request->string('password')->toString(), $current instanceof PersonalAccessToken ? $current->id : null);

        return $this->ok(['revoked' => $revoked], __('api.auth.password_changed'));
    }
}
