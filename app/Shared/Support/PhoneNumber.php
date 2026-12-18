<?php

namespace App\Shared\Support;

use Propaganistas\LaravelPhone\PhoneNumber as LibPhoneNumber;
use Throwable;

/**
 * Normalizes user-typed phone numbers to E.164 (+201001234567), the only format stored in the database.
 *
 * Accepts "+20 100 123 4567", "00201001234567" or a national number ("01001234567") with a country.
 * Login, registration and password reset all go through here, so the same person always maps to the same row.
 */
final class PhoneNumber
{
    public const DEFAULT_COUNTRY = 'EG';

    public static function normalize(?string $value, ?string $country = null): ?string
    {
        $value = trim((string) $value);

        if ($value === '') {
            return null;
        }

        if (str_starts_with($value, '00')) {
            $value = '+'.substr($value, 2);
        }

        try {
            $phone = new LibPhoneNumber($value, strtoupper($country ?: self::DEFAULT_COUNTRY));

            return $phone->isValid() ? $phone->formatE164() : null;
        } catch (Throwable) {
            return null;
        }
    }

    /** "+201001234567" → "+20•••••••4567": enough for a person to recognize their own number. */
    public static function mask(string $e164): string
    {
        $length = strlen($e164);

        if ($length <= 7) {
            return $e164;
        }

        return substr($e164, 0, 3).str_repeat('•', $length - 7).substr($e164, -4);
    }
}
