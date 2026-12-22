<?php

namespace App\Modules\AccessLink\Http\Resources;

use App\Modules\AccessLink\Models\GuestSession;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin GuestSession */
final class GuestSessionResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'display_name' => $this->display_name,
            'status' => $this->status->value,
            // Allowed in (`approved`) and really in the room at the moment are two things.
            'is_inside' => $this->isInside(),
            'expires_at' => $this->expires_at->toIso8601String(),
            'decided_at' => $this->decided_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
