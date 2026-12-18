<?php

namespace App\Modules\Organization\Http\Resources;

use App\Modules\Organization\Models\Organization;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Short organization shape used inside other payloads (memberships, lists).
 *
 * @mixin Organization
 */
final class OrganizationSummaryResource extends JsonResource
{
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
            'timezone' => $this->timezone,
            'locale' => $this->locale,
        ];
    }
}
