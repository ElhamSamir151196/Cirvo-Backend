<?php

namespace App\Modules\Member\Http\Requests;

use App\Modules\Member\DTOs\AcceptInvitationData;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Password;

/**
 * Accept an invitation link. New accounts send name + password + password_confirmation;
 * existing accounts send only their current password. `device_name` labels the new session.
 */
final class AcceptInvitationRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['nullable', 'string', 'min:2', 'max:120'],
            'password' => ['required', 'string', 'max:128', ...($this->filled('name') ? ['confirmed', Password::defaults()] : [])],
            'device_name' => ['nullable', 'string', 'max:100'],
        ];
    }

    public function toDto(string $token): AcceptInvitationData
    {
        return new AcceptInvitationData(
            token: $token,
            password: $this->string('password')->toString(),
            name: $this->filled('name') ? trim($this->string('name')->toString()) : null,
            deviceName: $this->filled('device_name') ? $this->string('device_name')->toString() : 'Web',
            ipAddress: $this->ip(),
            userAgent: $this->userAgent(),
            locale: app()->getLocale(),
        );
    }
}
