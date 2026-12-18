<?php

namespace App\Modules\Workspace\Http\Resources;

use App\Modules\Workspace\Models\Workspace;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Workspace */
final class WorkspaceResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'slug' => $this->slug,
            'description' => $this->description,
            'is_default' => $this->is_default,
            // The map itself is served by GET .../map (it can be large).
            'map' => $this->mapSize() === null ? null : [
                ...$this->mapSize(),
                'tile_size' => (int) ($this->map_config['tilewidth'] ?? 32),
            ],
            'rooms_count' => $this->whenCounted('rooms'),
            'rooms' => RoomResource::collection($this->whenLoaded('rooms')),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
