<?php

namespace App\Modules\SuperAdmin\Http\Resources;

use App\Modules\SuperAdmin\Models\PlatformAuditLog;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin PlatformAuditLog
 */
final class PlatformAuditLogResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'action' => $this->action->value,
            'actor' => $this->actor_id === null && $this->actor_name === null ? null : ['id' => $this->actor_id, 'name' => $this->actor_name],
            'organization' => $this->organization_id === null ? null : [
                'id' => $this->organization_id,
                'slug' => $this->organization?->slug,
                'name' => $this->organization?->name,
            ],
            'target_user' => $this->target_user_id === null ? null : [
                'id' => $this->target_user_id,
                'name' => $this->targetUser?->name,
            ],
            'subject_label' => $this->subject_label,
            'reason' => $this->reason,
            'ip_address' => $this->ip_address,
            'created_at' => $this->created_at->toIso8601String(),
        ];
    }
}
