<?php

namespace App\Modules\Workspace\Http\Requests;

use App\Shared\Http\Requests\Concerns\TranslatesAttributes;
use App\Shared\Tenancy\TenantContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Who may enter a private room: user ids that must be members of the current organization. */
final class SyncRoomMembersRequest extends FormRequest
{
    use TranslatesAttributes;

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'user_ids' => ['present', 'array', 'max:500'],
            'user_ids.*' => [
                'bail', 'uuid', 'distinct',
                Rule::exists('organization_members', 'user_id')->where('organization_id', app(TenantContext::class)->id()),
            ],
        ];
    }

    /**
     * @return array<int, string>
     */
    public function userIds(): array
    {
        return array_values(array_unique((array) $this->input('user_ids', [])));
    }
}
