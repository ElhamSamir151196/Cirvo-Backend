<?php

namespace App\Modules\Contact\Http\Resources;

use App\Modules\Contact\Models\ContactMessage;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin ContactMessage
 */
final class ContactMessageResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'organization' => $this->organization,
            'email' => $this->email,
            'phone' => $this->phone,
            'team_size' => $this->team_size->value,
            'message' => $this->message,
            'locale' => $this->locale,
            'status' => $this->status->value,
            'handled_by' => $this->whenLoaded('handler', fn () => $this->handler === null ? null : [
                'id' => $this->handler->id,
                'name' => $this->handler->name,
            ]),
            'handled_at' => $this->handled_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
