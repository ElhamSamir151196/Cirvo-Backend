<?php

namespace App\Modules\Contact\Http\Requests;

use App\Modules\Contact\DTOs\ContactMessageData;
use App\Modules\Contact\Enums\TeamSize;
use App\Shared\Support\PhoneNumber;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * "Send us a message" form on the public Contact page. Phone is optional here (email is how sales
 * replies). `website` is a hidden honeypot field: people leave it empty, simple bots fill it.
 */
final class SendContactMessageRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $normalized = PhoneNumber::normalize($this->input('phone'), $this->input('country_code'));

        if ($normalized !== null) {
            $this->merge(['phone' => $normalized]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'organization' => ['nullable', 'string', 'max:150'],
            'email' => ['required', 'string', 'email', 'max:190'],
            'phone' => ['nullable', 'string', 'max:20', 'phone:INTERNATIONAL'],
            'country_code' => ['nullable', 'string', 'size:2'],
            'team_size' => ['required', Rule::enum(TeamSize::class)],
            'message' => ['required', 'string', 'min:10', 'max:3000'],
            'website' => ['nullable', 'string', 'max:200'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'organization' => __('api.attributes.organization'),
            'team_size' => __('api.attributes.team_size'),
            'message' => __('api.attributes.contact_message'),
        ];
    }

    public function isBot(): bool
    {
        return $this->filled('website');
    }

    public function toDto(): ContactMessageData
    {
        $organization = trim($this->string('organization')->toString());

        return new ContactMessageData(
            name: trim($this->string('name')->toString()),
            organization: $organization === '' ? null : $organization,
            email: mb_strtolower(trim($this->string('email')->toString())),
            phone: $this->filled('phone') ? $this->string('phone')->toString() : null,
            teamSize: $this->enum('team_size', TeamSize::class),
            message: trim($this->string('message')->toString()),
            locale: app()->getLocale(),
            ip: $this->ip(),
        );
    }
}
