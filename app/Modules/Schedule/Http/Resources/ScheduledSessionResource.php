<?php

namespace App\Modules\Schedule\Http\Resources;

use App\Modules\Schedule\Models\ScheduledSession;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One calendar block. `starts_at`/`ends_at` are UTC (ISO 8601); `date`, `start_time`, `end_time` are local
 * in `policy.timezone`, so clients can place blocks without timezone math. `excused` (only for "my sessions")
 * says the signed-in member has an approved absence that day.
 *
 * @mixin ScheduledSession
 */
final class ScheduledSessionResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'schedule_id' => $this->schedule_id,
            'title' => $this->title,
            'color' => $this->schedule->color->value,
            'date' => $this->local_date->toDateString(),
            'start_time' => $this->policy['start_time'],
            'end_time' => $this->policy['end_time'],
            'starts_at' => $this->starts_at->toIso8601ZuluString(),
            'ends_at' => $this->ends_at->toIso8601ZuluString(),
            'status' => $this->status->value,
            'phase' => $this->phase(),
            'cancel_reason' => $this->cancel_reason,
            'policy' => $this->policy,
            'room' => $this->room ? ['id' => $this->room->id, 'name' => $this->room->name, 'slug' => $this->room->slug] : null,
            'members_count' => $this->whenCounted('members'),
            'excused_count' => $this->when($this->resource->hasAttribute('excused_count'), fn () => (int) $this->resource->getAttribute('excused_count')),
            'excused' => $this->when($this->resource->hasAttribute('my_absence_id'), fn () => $this->resource->getAttribute('my_absence_id') !== null),
        ];
    }
}
