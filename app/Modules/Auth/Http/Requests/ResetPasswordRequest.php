<?php

namespace App\Modules\Auth\Http\Requests;

use App\Modules\Auth\DTOs\ResetPasswordData;
use App\Shared\Http\Requests\Concerns\NormalizesPhone;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Password;

final class ResetPasswordRequest extends FormRequest
{
    use NormalizesPhone;

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'phone' => $this->phoneRules(),
            ...$this->countryCodeRules(),
            'code' => ['required', 'string', 'digits:'.config('auth.otp.length')],
            'password' => ['required', 'string', 'confirmed', Password::defaults()],
            'revoke_other_sessions' => ['sometimes', 'boolean'],
        ];
    }

    public function toDto(): ResetPasswordData
    {
        return new ResetPasswordData(
            phone: $this->string('phone')->toString(),
            code: $this->string('code')->toString(),
            password: $this->string('password')->toString(),
            revokeOtherSessions: $this->boolean('revoke_other_sessions', true),
        );
    }
}
