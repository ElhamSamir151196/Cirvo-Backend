<?php

namespace App\Modules\AccessLink\Actions;

use App\Models\User;
use App\Modules\AccessLink\Enums\AccessLinkStatus;
use App\Modules\AccessLink\Enums\GuestStatus;
use App\Modules\AccessLink\Exceptions\LinkUnavailable;
use App\Modules\AccessLink\Models\AccessLink;
use App\Modules\Audit\Enums\AuditAction;
use App\Modules\Audit\Services\AuditLogger;
use Illuminate\Support\Facades\DB;

/**
 * Revokes a link: it stops working at once, guests still waiting are turned away and guests
 * already inside lose their session.
 * Only an active link can be revoked.
 */
final class RevokeAccessLinkAction
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function execute(AccessLink $link, User $actor, ?string $reason = null): AccessLink
    {
        return DB::transaction(function () use ($link, $actor, $reason): AccessLink {
            /** @var AccessLink $locked */
            $locked = AccessLink::query()->lockForUpdate()->findOrFail($link->id);

            if ($locked->status() !== AccessLinkStatus::Active) {
                throw new LinkUnavailable;
            }

            $locked->forceFill(['revoked_at' => now(), 'revoked_by' => $actor->id])->save();
            $locked->guests()->where('status', GuestStatus::Pending)->update([
                'status' => GuestStatus::Denied, 'decided_by' => $actor->id, 'decided_at' => now(),
            ]);
            $locked->guests()->where('status', GuestStatus::Approved)->where('expires_at', '>', now())->update(['expires_at' => now()]);

            $this->audit->record(AuditAction::LinkRevoked, $locked, $locked->name, reason: $reason, actor: $actor);

            return $locked;
        });
    }
}
