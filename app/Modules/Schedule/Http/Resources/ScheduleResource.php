<?php

namespace App\Modules\Schedule\Http\Resources;

use App\Modules\Schedule\Models\Schedule;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A schedule rule. `participants` ({users, teams}) is set by Schedule::loadParticipants.
 *
 * @mixin Schedule
 */
final class ScheduleResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'color' => $this->color->value,
            'kind' => $this->kind->value,
            'room' => $this->whenLoaded('room', fn () => $this->room ? ['id' => $this->room->id, 'name' => $this->room->name, 'slug' => $this->room->slug] : null),
            'timezone' => $this->timezone,
            'days' => $this->days === null ? null : array_map('intval', $this->days),
            'start_time' => $this->startTime(),
            'end_time' => $this->endTime(),
            'starts_on' => $this->starts_on->toDateString(),
            'ends_on' => $this->ends_on?->toDateString(),
            'grace_minutes' => $this->grace_minutes,
            'minimum_attendance_percent' => $this->minimum_attendance_percent,
            'break_minutes' => $this->break_minutes,
            'participants' => $this->when($this->resource->hasAttribute('participants'), fn () => $this->resource->getAttribute('participants')),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
