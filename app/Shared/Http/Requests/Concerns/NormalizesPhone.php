<?php

namespace App\Shared\Http\Requests\Concerns;

use App\Shared\Support\PhoneNumber;

/**
 * For FormRequests that receive a phone number.
 *
 * Input:  phone (any common format) + optional country_code (ISO-2, default EG).
 * After prepareForValidation(): `phone` holds the E.164 value when it is valid, so rules like
 * unique:users,phone compare the normalized number. Invalid numbers are left untouched and fail the
 * `phone` rule with a normal validation error.
 */
trait NormalizesPhone
{
    protected function prepareForValidation(): void
    {
        $normalized = PhoneNumber::normalize($this->input('phone'), $this->input('country_code'));

        if ($normalized !== null) {
            $this->merge(['phone' => $normalized]);
        }
    }

    /**
     * @return array<int, mixed>
     */
    protected function phoneRules(): array
    {
        return ['required', 'string', 'max:20', 'phone:INTERNATIONAL'];
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    protected function countryCodeRules(): array
    {
        return ['country_code' => ['nullable', 'string', 'size:2']];
    }
}
