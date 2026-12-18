<?php

namespace App\Modules\Auth\Http\Requests;

use App\Modules\Auth\DTOs\LoginData;
use App\Shared\Http\Requests\Concerns\NormalizesPhone;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;

final class LoginRequest extends FormRequest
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
            'password' => ['required', 'string', 'max:255'],
            'device_name' => ['nullable', 'string', 'max:100'],
        ];
    }

    public function toDto(): LoginData
    {
        return new LoginData(
            phone: $this->string('phone')->toString(),
            password: $this->string('password')->toString(),
            deviceName: $this->filled('device_name')
                ? $this->string('device_name')->toString()
                : (Str::limit((string) $this->userAgent(), 100, '') ?: 'Unknown device'),
            ipAddress: $this->ip(),
            userAgent: $this->userAgent(),
        );
    }
}
