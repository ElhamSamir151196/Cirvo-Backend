<?php

namespace App\Modules\Admission\Http\Resources;

use App\Modules\Admission\Models\RoomEntryRequest;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin RoomEntryRequest */
final class RoomEntryRequestResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'status' => $this->status->value,
            'room' => ['id' => $this->room->id, 'name' => $this->room->name, 'slug' => $this->room->slug],
        ];
    }
}
