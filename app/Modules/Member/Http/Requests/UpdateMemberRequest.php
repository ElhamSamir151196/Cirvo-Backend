<?php

namespace App\Modules\Member\Http\Requests;

use App\Modules\Member\DTOs\UpdateMemberData;
use App\Modules\Organization\Enums\OrganizationRole;
use App\Shared\Tenancy\TenantContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** PATCH a member: `role` and/or `team_id` (null removes the member from their team). */
final class UpdateMemberRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'role' => ['sometimes', 'required', Rule::enum(OrganizationRole::class)],
            'team_id' => [
                'sometimes', 'nullable', 'uuid',
                Rule::exists('teams', 'id')->where('organization_id', app(TenantContext::class)->id()),
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['role' => __('api.attributes.role'), 'team_id' => __('api.attributes.team_id')];
    }

    public function toDto(): UpdateMemberData
    {
        return new UpdateMemberData(
            role: $this->has('role') ? $this->enum('role', OrganizationRole::class) : null,
            changeTeam: $this->exists('team_id'),
            teamId: $this->input('team_id'),
        );
    }
}
