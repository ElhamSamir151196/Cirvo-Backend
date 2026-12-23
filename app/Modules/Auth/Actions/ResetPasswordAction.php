<?php

namespace App\Modules\Auth\Actions;

use App\Models\User;
use App\Modules\Auth\DTOs\ResetPasswordData;
use App\Modules\Auth\Enums\OtpPurpose;
use App\Modules\Auth\Exceptions\InvalidOtp;
use App\Modules\Auth\Services\OtpService;
use App\Shared\Integrations\Sms\Jobs\SendSmsJob;
use App\Shared\Integrations\Sms\SmsMessage;
use Illuminate\Support\Facades\DB;

/**
 * Verifies the SMS code and sets the new password (design: 4-digit code + new password → Verify).
 *
 * After success: other sessions are signed out (default), the phone is marked verified (the user
 * proved they own it), and the owner gets an SMS that the password changed (SRS §4.2).
 */
final class ResetPasswordAction
{
    public function __construct(private readonly OtpService $otp) {}

    public function execute(ResetPasswordData $data): void
    {
        $user = User::query()->where('phone', $data->phone)->first();

        if ($user === null || ! $user->isActive()) {
            throw new InvalidOtp; // same answer as a wrong code: never reveal whether the phone exists
        }

        // Consumed outside the transaction on purpose: a wrong guess must still count as an attempt.
        $this->otp->consume($data->phone, OtpPurpose::PasswordReset, $data->code);

        DB::transaction(function () use ($user, $data): void {
            $user->forceFill([
                'password' => $data->password,
                'must_change_password' => false,
                'phone_verified_at' => $user->phone_verified_at ?? now(),
            ])->save();

            if ($data->revokeOtherSessions) {
                $user->tokens()->delete();
            }
        });

        SendSmsJob::dispatch(new SmsMessage($user->phone, __('sms.password_changed', [], $user->locale)));
    }
}
