<?php

namespace App\Modules\Member\Http\Resources;

use App\Modules\Organization\Models\OrganizationMember;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One row of the Members table. `id` is the membership id (used in /members/{id} URLs).
 * The role is read in bulk beforehand (MemberQuery::withRoles) and set as `role_name`.
 *
 * @mixin OrganizationMember
 */
final class MemberResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'user' => [
                'id' => $this->user->id,
                'name' => $this->user->name,
                'phone' => $this->user->phone,
                'last_login_at' => $this->user->last_login_at?->toIso8601String(),
            ],
            'role' => $this->getAttribute('role_name'),
            'team' => $this->team === null ? null : new TeamResource($this->team),
            'status' => $this->status->value,
            'is_owner' => $this->user_id === $this->organization->owner_id,
            'is_you' => $this->user_id === $request->user()?->getAuthIdentifier(),
            'joined_at' => $this->joined_at?->toIso8601String(),
        ];
    }
}
