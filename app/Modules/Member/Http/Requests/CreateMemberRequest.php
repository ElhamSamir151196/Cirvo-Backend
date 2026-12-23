<?php

namespace App\Modules\Member\Http\Requests;

use App\Modules\Member\DTOs\CreateMemberData;
use App\Modules\Organization\Enums\OrganizationRole;
use App\Shared\Http\Requests\Concerns\NormalizesPhone;
use App\Shared\Tenancy\TenantContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

/**
 * "Add member": a new account made by the admin. Mentors and students only; admins are invited. A phone that
 * already has an account can't be used: its owner must accept an invitation with their own password.
 */
final class CreateMemberRequest extends FormRequest
{
    use NormalizesPhone;

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'phone' => ['bail', ...$this->phoneRules(), Rule::unique('users', 'phone')],
            ...$this->countryCodeRules(),
            'password' => ['required', 'string', Password::defaults()],
            'role' => ['required', Rule::in([OrganizationRole::Mentor->value, OrganizationRole::Student->value])],
            'team_id' => ['nullable', 'uuid', Rule::exists('teams', 'id')->where('organization_id', app(TenantContext::class)->id())],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['phone.unique' => __('api.members.phone_has_account')];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['role' => __('api.attributes.role'), 'team_id' => __('api.attributes.team_id')];
    }

    public function toDto(): CreateMemberData
    {
        return new CreateMemberData(
            name: trim($this->string('name')->toString()),
            phone: $this->string('phone')->toString(),
            password: $this->string('password')->toString(),
            role: $this->enum('role', OrganizationRole::class),
            teamId: $this->input('team_id'),
            locale: app()->getLocale(),
        );
    }
}
