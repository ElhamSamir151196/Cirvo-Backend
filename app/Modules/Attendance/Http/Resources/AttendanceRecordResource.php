<?php

namespace App\Modules\Attendance\Http\Resources;

use App\Modules\Attendance\DTOs\PresencePolicy;
use App\Modules\Attendance\Models\AttendanceRecord;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One attendance row. Times are UTC (`*_at`) plus local "HH:MM" in the session's timezone.
 * Durations are minutes; counted lateness is rounded up, so "late" never shows "0 min".
 * `connected_minutes` is confirmed connected time: it is not a measure of productive work (SRS §5.4).
 *
 * @mixin AttendanceRecord
 */
final class AttendanceRecordResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $session = $this->session;
        $timezone = $session->policy['timezone'];

        return [
            'id' => $this->id,
            'member' => [
                'id' => $this->user->id,
                'name' => $this->user->name,
                'role' => $this->when($this->resource->hasAttribute('role'), fn () => $this->resource->getAttribute('role')),
                'team' => $this->when($this->resource->hasAttribute('team'), fn () => $this->resource->getAttribute('team')),
            ],
            'session' => [
                'id' => $session->id,
                'title' => $session->title,
                'color' => $session->schedule->color->value,
                'date' => $session->local_date->toDateString(),
                'start_time' => $session->policy['start_time'],
                'end_time' => $session->policy['end_time'],
                'timezone' => $timezone,
                'grace_minutes' => (int) $session->policy['grace_minutes'],
                'room' => $session->room?->name,
            ],
            'first_join' => $this->first_join_at?->copy()->setTimezone($timezone)->format('H:i'),
            'first_join_at' => $this->first_join_at?->toIso8601ZuluString(),
            'last_leave_at' => $this->last_leave_at?->toIso8601ZuluString(),
            'raw_lateness_minutes' => (int) ceil($this->raw_lateness_seconds / 60),
            'counted_lateness_minutes' => (int) ceil($this->counted_lateness_seconds / 60),
            'scheduled_minutes' => intdiv($session->ends_at->getTimestamp() - $session->starts_at->getTimestamp(), 60),
            'connected_minutes' => intdiv($this->connected_seconds, 60),
            'break_minutes' => intdiv($this->break_seconds, 60),
            'idle_minutes' => intdiv($this->idle_seconds, 60),
            'disconnects' => $this->disconnects,
            // Minutes between the last confirmed presence and the scheduled end (0 if stayed to the end).
            'left_early_minutes' => $this->last_leave_at === null ? 0 : max(0, intdiv($session->ends_at->getTimestamp() - $this->last_leave_at->getTimestamp(), 60)),
            'verification_ends_at' => $session->ends_at->copy()->addSeconds(PresencePolicy::VERIFICATION_SECONDS)->toIso8601ZuluString(),
            'status' => $this->status->value,
            'review_reason' => $this->review_reason,
            'adjusted' => $this->isAdjusted(),
            'final' => $this->finalized_at !== null,
            'pending_request' => $this->whenLoaded('pendingRequest', fn () => $this->pendingRequest ? [
                'id' => $this->pendingRequest->id,
                'requested_status' => $this->pendingRequest->requested_status?->value,
                'reason' => $this->pendingRequest->reason,
                'requested_by' => $this->pendingRequest->requester?->name,
                'created_at' => $this->pendingRequest->created_at->toIso8601String(),
            ] : null),
            'adjustments' => $this->whenLoaded('adjustments', fn () => $this->adjustments->map(fn ($adjustment) => [
                'id' => $adjustment->id,
                'reason' => $adjustment->reason,
                'before' => $adjustment->before,
                'after' => $adjustment->after,
                'actor' => $adjustment->actor?->name,
                'created_at' => $adjustment->created_at->toIso8601String(),
            ])->values()),
        ];
    }
}
