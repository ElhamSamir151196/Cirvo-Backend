<?php

namespace App\Modules\Schedule\Http\Resources;

use App\Modules\Schedule\Models\Holiday;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Holiday */
final class HolidayResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return ['id' => $this->id, 'date' => $this->date->toDateString(), 'name' => $this->name];
    }
}
