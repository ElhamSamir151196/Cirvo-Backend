<?php

namespace App\Modules\SuperAdmin\Http\Resources;

use App\Modules\Audit\Models\AuditLog;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One entry of a company's (or a user's) audit history, as the platform operator sees it.
 *
 * Metadata only: `before` / `after` are left out on purpose, because some of them carry customer
 * content (for example the text of a removed message).
 *
 * @mixin AuditLog
 */
final class PlatformHistoryEntryResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'action' => $this->action->value,
            'organization' => $this->whenLoaded('organization', fn () => $this->organization === null ? null : [
                'id' => $this->organization->id,
                'slug' => $this->organization->slug,
                'name' => $this->organization->name,
            ]),
            'actor' => $this->actor_id === null ? null : ['id' => $this->actor_id, 'name' => $this->actor_name],
            'subject' => $this->subject_id === null ? null : [
                'type' => $this->subject_type,
                'id' => $this->subject_id,
                'label' => $this->subject_label,
            ],
            'reason' => $this->reason,
            'created_at' => $this->created_at->toIso8601String(),
        ];
    }
}
