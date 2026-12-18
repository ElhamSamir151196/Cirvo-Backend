<?php

namespace App\Modules\Member\Http\Resources;

use App\Models\User;
use App\Modules\Member\Models\Invitation;
use App\Shared\Support\PhoneNumber;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Public view of an invitation link (before accepting). The phone is masked.
 * `has_account` tells the client which form to show: "create account" or "enter your password".
 *
 * @mixin Invitation
 */
final class InvitationPreviewResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'organization' => ['name' => $this->organization->name, 'slug' => $this->organization->slug],
            'role' => $this->role->value,
            'phone' => PhoneNumber::mask($this->phone),
            'has_account' => User::query()->where('phone', $this->phone)->exists(),
            'expires_at' => $this->expires_at->toIso8601String(),
        ];
    }
}
