<?php

namespace App\Modules\Workspace\Http\Resources;

use App\Modules\Workspace\Models\Room;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A room card. `can_enter` is computed by RoomAccess and set by the controller (attribute "can_enter").
 * `members` (people allowed into a private room) is included only for room managers.
 *
 * @mixin Room
 */
final class RoomResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'workspace_id' => $this->workspace_id,
            'name' => $this->name,
            'slug' => $this->slug,
            'type' => $this->type->value,
            'color' => $this->color->value,
            'is_private' => $this->is_private,
            'allow_guests' => $this->allow_guests,
            'features' => $this->features,
            'capacity' => $this->capacity,
            'area' => $this->area,
            'can_enter' => $this->when($this->resource->hasAttribute('can_enter'), fn () => (bool) $this->resource->getAttribute('can_enter')),
            'members_count' => $this->whenCounted('members'),
            'members' => $this->whenLoaded('members', fn () => $this->members->map(fn ($user) => [
                'id' => $user->id,
                'name' => $user->name,
            ])->values()),
        ];
    }
}
