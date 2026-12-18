<?php

namespace App\Modules\Member\Http\Requests;

use App\Modules\Member\DTOs\InviteMembersData;
use App\Modules\Organization\Enums\OrganizationRole;
use App\Shared\Support\PhoneNumber;
use App\Shared\Tenancy\TenantContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * "Invite members" modal. `phones` is an array (the web splits the textarea by line);
 * each entry may be in any common format and is normalized to E.164 before validation.
 * An invalid line fails as `phones.{index}` so the client can point at it.
 */
final class InviteMembersRequest extends FormRequest
{
    public const MAX_PHONES = 50;

    protected function prepareForValidation(): void
    {
        $phones = $this->input('phones');

        if (! is_array($phones)) {
            return;
        }

        $country = $this->input('country_code');

        $this->merge(['phones' => array_values(array_map(
            fn ($phone) => is_string($phone) ? (PhoneNumber::normalize($phone, $country) ?? trim($phone)) : $phone,
            array_filter($phones, fn ($phone) => $phone !== null && (! is_string($phone) || trim($phone) !== '')),
        ))]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'phones' => ['required', 'array', 'min:1', 'max:'.self::MAX_PHONES],
            'phones.*' => ['required', 'string', 'max:20', 'phone:INTERNATIONAL'],
            'country_code' => ['nullable', 'string', 'size:2'],
            'role' => ['required', Rule::enum(OrganizationRole::class)],
            'team_id' => [
                'nullable', 'uuid',
                Rule::exists('teams', 'id')->where('organization_id', app(TenantContext::class)->id()),
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'phones' => __('api.attributes.phones'),
            'phones.*' => __('api.attributes.phone_line'),
            'role' => __('api.attributes.role'),
            'team_id' => __('api.attributes.team_id'),
        ];
    }

    public function toDto(): InviteMembersData
    {
        return new InviteMembersData(
            phones: array_values($this->input('phones')),
            role: $this->enum('role', OrganizationRole::class),
            teamId: $this->input('team_id'),
        );
    }
}
