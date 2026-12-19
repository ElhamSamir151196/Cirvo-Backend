<?php

namespace App\Modules\SuperAdmin\Http\Resources;

use App\Modules\Organization\Models\Organization;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Organization as the platform operator sees it. No customer content.
 *
 * `members_count` comes with the list; `stats` (PlatformOrganizationStats) with the detail page.
 *
 * @mixin Organization
 */
final class PlatformOrganizationResource extends JsonResource
{
    /** @var array<string, mixed>|null */
    private ?array $stats = null;

    /**
     * @param  array<string, mixed>  $stats  from PlatformOrganizationStats
     */
    public function withStats(array $stats): static
    {
        $this->stats = $stats;

        return $this;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'slug' => $this->slug,
            'name' => $this->name,
            'status' => $this->status->value,
            'expected_students' => $this->expected_students?->value,
            'timezone' => $this->timezone,
            'locale' => $this->locale,
            'owner' => $this->whenLoaded('owner', fn () => $this->owner === null ? null : [
                'id' => $this->owner->id,
                'name' => $this->owner->name,
                'phone' => $this->owner->phone,
            ]),
            'members_count' => $this->whenCounted('members_count'),
            'stats' => $this->when($this->stats !== null, fn () => $this->stats),
            'rejection_reason' => $this->rejection_reason,
            'suspension_reason' => $this->suspension_reason,
            'approved_at' => $this->approved_at?->toIso8601String(),
            'rejected_at' => $this->rejected_at?->toIso8601String(),
            'suspended_at' => $this->suspended_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
