<?php

namespace App\Modules\Auth\Http\Resources;

use App\Models\User;
use App\Modules\Organization\Http\Resources\MembershipResource;
use App\Modules\Organization\Services\MembershipAccessService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The signed-in user with every organization they belong to (role + permissions per organization).
 * Returned by login and GET /auth/me.
 *
 * @mixin User
 */
final class AuthUserResource extends JsonResource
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
            'email' => $this->email,
            'locale' => $this->locale,
            'is_super_admin' => $this->isSuperAdmin(),
            'must_change_password' => $this->must_change_password,
            'phone_verified_at' => $this->phone_verified_at?->toIso8601String(),
            'last_login_at' => $this->last_login_at?->toIso8601String(),
            'memberships' => MembershipResource::collection(
                app(MembershipAccessService::class)->forUser($this->resource)
            )->resolve($request),
        ];
    }
}
