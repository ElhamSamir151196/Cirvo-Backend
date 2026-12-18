<?php

namespace App\Modules\Auth\Services;

use App\Modules\Auth\Enums\OtpPurpose;
use App\Modules\Auth\Exceptions\InvalidOtp;
use App\Modules\Auth\Models\OtpCode;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Database\Eloquent\Builder;

/**
 * Issues and verifies one-time codes (SRS §4.2: expire, single-use, attempt-limited).
 *
 * - Only an HMAC of the code (keyed with APP_KEY) is stored, never the code itself.
 * - Issuing a new code invalidates older unused codes for the same phone + purpose.
 * - Each wrong guess is counted atomically; after max_attempts the code is burned.
 * - A correct code is consumed atomically, so it can never be used twice (even by parallel requests).
 */
final class OtpService
{
    public function __construct(private readonly Config $config) {}

    /** Creates a new code and returns it in plain text (to be sent by SMS, never returned by the API). */
    public function issue(string $phone, OtpPurpose $purpose, ?string $ip = null): string
    {
        $length = (int) $this->config->get('auth.otp.length', 4);
        $code = str_pad((string) random_int(0, (10 ** $length) - 1), $length, '0', STR_PAD_LEFT);

        $this->pending($phone, $purpose)->update(['expires_at' => now()]);

        OtpCode::query()->create([
            'phone' => $phone,
            'purpose' => $purpose,
            'code_hash' => $this->hash($code),
            'expires_at' => now()->addMinutes((int) $this->config->get('auth.otp.ttl_minutes', 10)),
            'ip_address' => $ip,
        ]);

        return $code;
    }

    /**
     * Verifies and consumes the latest code for this phone + purpose.
     *
     * @throws InvalidOtp
     */
    public function consume(string $phone, OtpPurpose $purpose, string $code): void
    {
        $maxAttempts = (int) $this->config->get('auth.otp.max_attempts', 5);

        $otp = $this->pending($phone, $purpose)->latest()->first();

        if ($otp === null || $otp->attempts >= $maxAttempts) {
            throw new InvalidOtp;
        }

        if (! hash_equals($otp->code_hash, $this->hash($code))) {
            OtpCode::query()->whereKey($otp->id)->increment('attempts');

            throw new InvalidOtp;
        }

        $consumed = OtpCode::query()
            ->whereKey($otp->id)
            ->whereNull('consumed_at')
            ->where('attempts', '<', $maxAttempts)
            ->update(['consumed_at' => now()]);

        if ($consumed !== 1) {
            throw new InvalidOtp;
        }
    }

    /** @return Builder<OtpCode> */
    private function pending(string $phone, OtpPurpose $purpose): Builder
    {
        return OtpCode::query()
            ->where('phone', $phone)
            ->where('purpose', $purpose)
            ->whereNull('consumed_at')
            ->where('expires_at', '>', now());
    }

    private function hash(string $code): string
    {
        return hash_hmac('sha256', $code, (string) $this->config->get('app.key'));
    }
}
