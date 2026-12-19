<?php

namespace App\Modules\SuperAdmin\Http\Resources;

use App\Models\User;
use App\Modules\Organization\Models\OrganizationMember;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * An account as the platform operator sees it.
 *
 * The list sends `organizations_count`; the detail page also loads `memberships`
 * (each with `role_name` set beforehand) and `tokens` (signed-in devices).
 *
 * @mixin User
 */
final class PlatformUserResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'phone' => $this->phone,
            'status' => $this->status->value,
            'is_super_admin' => $this->is_super_admin,
            'locale' => $this->locale,
            'suspension_reason' => $this->suspension_reason,
            'suspended_at' => $this->suspended_at?->toIso8601String(),
            'last_login_at' => $this->last_login_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
            'organizations_count' => $this->whenCounted('memberships'),
            'memberships' => $this->whenLoaded('memberships', fn () => $this->memberships->map(fn (OrganizationMember $m) => [
                'id' => $m->id,
                'status' => $m->status->value,
                'role' => $m->getAttribute('role_name'),
                'joined_at' => $m->joined_at?->toIso8601String(),
                'organization' => $m->organization === null ? null : [
                    'id' => $m->organization->id,
                    'slug' => $m->organization->slug,
                    'name' => $m->organization->name,
                    'status' => $m->organization->status->value,
                ],
            ])->values()),
            'sessions' => $this->whenLoaded('tokens', fn () => $this->tokens->map(fn (PersonalAccessToken $token) => [
                'id' => $token->id,
                'device_name' => $token->name,
                'ip_address' => $token->getAttribute('ip_address'),
                'user_agent' => $token->getAttribute('user_agent'),
                'last_used_at' => $token->last_used_at?->toIso8601String(),
                'created_at' => $token->created_at?->toIso8601String(),
            ])->values()),
        ];
    }
}
