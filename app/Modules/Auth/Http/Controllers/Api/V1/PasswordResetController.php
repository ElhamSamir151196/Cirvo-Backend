<?php

namespace App\Modules\Auth\Http\Controllers\Api\V1;

use App\Modules\Auth\Actions\RequestPasswordResetAction;
use App\Modules\Auth\Actions\ResetPasswordAction;
use App\Modules\Auth\Http\Requests\ForgotPasswordRequest;
use App\Modules\Auth\Http\Requests\ResetPasswordRequest;
use App\Shared\Http\Controllers\ApiController;
use Illuminate\Http\JsonResponse;

/**
 * @tags Auth
 */
final class PasswordResetController extends ApiController
{
    /**
     * Send a password reset code by SMS.
     *
     * Always answers the same way, registered phone or not. `resend_in` = seconds before the
     * client may ask again (show a countdown).
     *
     * @unauthenticated
     */
    public function send(ForgotPasswordRequest $request, RequestPasswordResetAction $action): JsonResponse
    {
        $resendIn = $action->execute($request->phone(), $request->ip());

        return $this->ok(['resend_in' => $resendIn], __('api.auth.reset_code_sent'));
    }

    /**
     * Reset the password with the SMS code.
     *
     * Error code `invalid_otp` (422) for a wrong, expired or already-used code.
     *
     * @unauthenticated
     */
    public function reset(ResetPasswordRequest $request, ResetPasswordAction $action): JsonResponse
    {
        $action->execute($request->toDto());

        return $this->ok(null, __('api.auth.password_reset'));
    }
}
