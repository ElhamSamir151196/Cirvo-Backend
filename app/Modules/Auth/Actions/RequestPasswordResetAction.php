<?php

namespace App\Modules\Auth\Actions;

use App\Models\User;
use App\Modules\Auth\Enums\OtpPurpose;
use App\Modules\Auth\Services\OtpService;
use App\Shared\Integrations\Sms\Jobs\SendSmsJob;
use App\Shared\Integrations\Sms\SmsMessage;
use Illuminate\Support\Facades\RateLimiter;

/**
 * "Forgot password": sends a one-time code by SMS (SRS §4.2).
 *
 * The response is identical whether or not the phone is registered (no account enumeration).
 * The resend cooldown is applied to every phone number, registered or not, for the same reason.
 *
 * @return int seconds until another code can be requested (drives the "Resend in 24s" countdown)
 */
final class RequestPasswordResetAction
{
    public function __construct(private readonly OtpService $otp) {}

    public function execute(string $phone, ?string $ip = null): int
    {
        $cooldown = (int) config('auth.otp.resend_seconds', 60);
        $key = 'otp-resend:'.OtpPurpose::PasswordReset->value.':'.$phone;

        if (RateLimiter::tooManyAttempts($key, 1)) {
            return RateLimiter::availableIn($key);
        }

        RateLimiter::hit($key, $cooldown);

        $user = User::query()->where('phone', $phone)->first();

        if ($user !== null && $user->isActive()) {
            $code = $this->otp->issue($phone, OtpPurpose::PasswordReset, $ip);

            SendSmsJob::dispatch(new SmsMessage($phone, __('sms.password_reset_code', [
                'code' => $code,
                'minutes' => config('auth.otp.ttl_minutes'),
            ], $user->locale)));
        }

        return $cooldown;
    }
}
