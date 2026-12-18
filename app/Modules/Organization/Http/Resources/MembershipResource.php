<?php

namespace App\Modules\Organization\Http\Resources;

use App\Modules\Organization\DTOs\MembershipAccess;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One organization the user belongs to, with their role and permissions there.
 * Clients use `permissions` only to show/hide UI; the API enforces them on every request.
 *
 * @property MembershipAccess $resource
 */
final class MembershipResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $membership = $this->resource->membership;

        return [
            'id' => $membership->id,
            'status' => $membership->status->value,
            'role' => $this->resource->role,
            'permissions' => $this->resource->permissions,
            'joined_at' => $membership->joined_at?->toIso8601String(),
            'organization' => new OrganizationSummaryResource($membership->organization),
        ];
    }
}
