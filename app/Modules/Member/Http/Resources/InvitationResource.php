<?php

namespace App\Modules\Member\Http\Resources;

use App\Modules\Member\Enums\InvitationStatus;
use App\Modules\Member\Models\Invitation;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * "Pending invites" tab. `status` is `expired` for a pending invitation whose link timed out
 * (it can still be resent, which issues a new link). `link` is the same link as in the SMS, for sharing
 * another way; null when it no longer works, or for invitations sent before links were kept.
 *
 * @mixin Invitation
 */
final class InvitationResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $expired = $this->status === InvitationStatus::Pending && $this->expires_at->isPast();

        return [
            'id' => $this->id,
            'phone' => $this->phone,
            'role' => $this->role->value,
            'team' => $this->team === null ? null : new TeamResource($this->team),
            'status' => $expired ? 'expired' : $this->status->value,
            'invited_by' => $this->inviter === null ? null : ['id' => $this->inviter->id, 'name' => $this->inviter->name],
            'link' => $this->link(),
            'send_count' => $this->send_count,
            'last_sent_at' => $this->last_sent_at?->toIso8601String(),
            'expires_at' => $this->expires_at->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
