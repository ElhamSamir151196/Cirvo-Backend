<?php

namespace App\Modules\Messaging\Http\Resources;

use App\Modules\Messaging\Models\Message;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A message. A deleted one keeps its place with `deleted: true` and no body.
 *
 * @mixin Message
 */
final class MessageResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(?Request $request = null): array
    {
        return [
            'id' => $this->id,
            'conversation_id' => $this->conversation_id,
            'seq' => $this->seq,
            'body' => $this->isDeleted() ? null : $this->body,
            'author' => $this->user_id === null ? null : ['id' => $this->user_id, 'name' => $this->author?->name],
            'client_id' => $this->client_id,
            'created_at' => $this->created_at->toIso8601ZuluString(),
            'edited_at' => $this->edited_at?->toIso8601ZuluString(),
            'deleted' => $this->isDeleted(),
        ];
    }
}
