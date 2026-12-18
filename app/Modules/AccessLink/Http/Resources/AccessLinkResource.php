<?php

namespace App\Modules\AccessLink\Http\Resources;

use App\Modules\AccessLink\Enums\AccessLinkType;
use App\Modules\AccessLink\Models\AccessLink;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A row of the Access links table. `url` is complete for private links; for guest and passwordless
 * links it ends with "…" (the token is not stored) and `url_is_partial` is true.
 *
 * @mixin AccessLink
 */
final class AccessLinkResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'type' => $this->type->value,
            'name' => $this->name,
            'url' => $this->displayUrl(),
            'url_is_partial' => $this->type !== AccessLinkType::Private,
            'status' => $this->status()->value,
            'workspace' => $this->whenLoaded('workspace', fn () => [
                'id' => $this->workspace->id, 'name' => $this->workspace->name, 'slug' => $this->workspace->slug,
            ]),
            'room' => $this->whenLoaded('room', fn () => $this->room === null ? null : [
                'id' => $this->room->id, 'name' => $this->room->name, 'slug' => $this->room->slug,
            ]),
            'target_user' => $this->whenLoaded('targetUser', fn () => $this->targetUser === null ? null : [
                'id' => $this->targetUser->id, 'name' => $this->targetUser->name,
            ]),
            'expires_at' => $this->expires_at?->toIso8601String(),
            'max_uses' => $this->max_uses,
            'uses_count' => $this->uses_count,
            'requires_approval' => $this->requires_approval,
            'permissions' => $this->permissions,
            'pending_guests_count' => $this->whenCounted('pendingGuests'),
            'created_by' => $this->whenLoaded('creator', fn () => $this->creator?->name),
            'last_used_at' => $this->last_used_at?->toIso8601String(),
            'revoked_at' => $this->revoked_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
