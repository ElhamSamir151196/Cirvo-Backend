<?php

namespace App\Modules\Member\Actions;

use App\Models\User;
use App\Modules\Audit\Enums\AuditAction;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Member\Enums\InvitationStatus;
use App\Modules\Member\Exceptions\InvitationNotPending;
use App\Modules\Member\Exceptions\InvitationResendTooSoon;
use App\Modules\Member\Models\Invitation;
use App\Modules\Member\Services\InvitationSender;
use App\Modules\Organization\Models\Organization;
use Illuminate\Support\Facades\DB;

/** Resend (new link, new 7-day window) or revoke a pending invitation. */
final class ManageInvitationAction
{
    public const RESEND_COOLDOWN_SECONDS = 60;

    public function __construct(
        private readonly InvitationSender $mailer,
        private readonly AuditLogger $audit,
    ) {}

    public function resend(Organization $organization, Invitation $invitation, User $actor): Invitation
    {
        return DB::transaction(function () use ($organization, $invitation, $actor): Invitation {
            $invitation = $this->lockPending($invitation);

            if ($invitation->last_sent_at?->gt(now()->subSeconds(self::RESEND_COOLDOWN_SECONDS))) {
                throw new InvitationResendTooSoon;
            }

            $this->mailer->issueAndSend($invitation, $actor, $organization->name);
            $this->audit->record(AuditAction::InvitationResent, $invitation, $invitation->phone, actor: $actor);

            return $invitation;
        });
    }

    public function revoke(Invitation $invitation, User $actor): Invitation
    {
        return DB::transaction(function () use ($invitation, $actor): Invitation {
            $invitation = $this->lockPending($invitation);
            $invitation->forceFill(['status' => InvitationStatus::Revoked, 'revoked_at' => now()])->save();
            $this->audit->record(AuditAction::InvitationRevoked, $invitation, $invitation->phone, actor: $actor);

            return $invitation;
        });
    }

    private function lockPending(Invitation $invitation): Invitation
    {
        /** @var Invitation $locked */
        $locked = Invitation::query()->lockForUpdate()->findOrFail($invitation->id);

        if ($locked->status !== InvitationStatus::Pending) {
            throw new InvitationNotPending;
        }

        return $locked;
    }
}
