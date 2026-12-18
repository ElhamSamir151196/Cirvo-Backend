<?php

namespace App\Modules\Messaging\Http\Resources;

use App\Models\User;
use App\Modules\Messaging\Models\Conversation;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A channel or direct conversation, with the viewer's unread count when listed.
 *
 * @mixin Conversation
 */
final class ConversationResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        // Set by the inbox when listing; absent right after a create or update.
        $extra = $this->resource->getAttributes();
        /** @var ?User $other */
        $other = $extra['other'] ?? null;

        return [
            'id' => $this->id,
            'kind' => $this->kind->value,
            'name' => $this->isChannel() ? $this->name : $other?->name,
            'slug' => $this->isChannel() ? $this->slug : null,
            'description' => $this->description,
            'audience' => $this->audience?->value,
            'team' => $this->team_id === null ? null : ['name' => $this->team?->name, 'slug' => $this->team?->slug],
            'is_default' => $this->is_default,
            'other' => $other === null ? null : ['id' => $other->id, 'name' => $other->name],
            'last_seq' => $this->last_seq,
            'last_read_seq' => (int) ($extra['last_read_seq'] ?? 0),
            'unread_count' => (int) ($extra['unread_count'] ?? 0),
            'last_message_at' => $this->last_message_at?->toIso8601ZuluString(),
        ];
    }
}
