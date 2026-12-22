<?php

namespace App\Modules\Member\Actions;

use App\Models\User;
use App\Modules\Audit\Enums\AuditAction;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Member\DTOs\InvitationBatch;
use App\Modules\Member\DTOs\InviteMembersData;
use App\Modules\Member\Enums\InvitationStatus;
use App\Modules\Member\Models\Invitation;
use App\Modules\Member\Services\InvitationSender;
use App\Modules\Organization\Models\Organization;
use App\Modules\Organization\Models\OrganizationMember;
use Illuminate\Support\Facades\DB;

/**
 * "Invite members" modal: one SMS invitation per phone number (SRS §4.3 member invitation).
 *
 * - Numbers that already belong to a member of this organization are skipped.
 * - Repeated numbers in the same request are skipped.
 * - A number with an older pending invitation gets a new one; the old link is revoked,
 *   so only the latest link works.
 * The phone may already have a Cirvo account in another organization: accepting then only
 * adds a membership (one person = one phone = one account across the platform).
 */
final class InviteMembersAction
{
    public function __construct(
        private readonly InvitationSender $mailer,
        private readonly AuditLogger $audit,
    ) {}

    public function execute(Organization $organization, User $inviter, InviteMembersData $data): InvitationBatch
    {
        return DB::transaction(function () use ($organization, $inviter, $data): InvitationBatch {
            $skipped = [];
            $phones = [];

            foreach ($data->phones as $phone) {
                if (in_array($phone, $phones, true)) {
                    $skipped[] = ['phone' => $phone, 'reason' => 'duplicate'];

                    continue;
                }
                $phones[] = $phone;
            }

            $memberPhones = OrganizationMember::query()
                ->where('organization_members.organization_id', $organization->id)
                ->join('users', 'users.id', '=', 'organization_members.user_id')
                ->whereIn('users.phone', $phones)
                ->pluck('users.phone')
                ->all();

            Invitation::query()
                ->whereIn('phone', $phones)
                ->where('status', InvitationStatus::Pending)
                ->update(['status' => InvitationStatus::Revoked, 'revoked_at' => now(), 'link_token' => null]);

            $invited = [];

            foreach ($phones as $phone) {
                if (in_array($phone, $memberPhones, true)) {
                    $skipped[] = ['phone' => $phone, 'reason' => 'already_member'];

                    continue;
                }

                $invitation = new Invitation([
                    'organization_id' => $organization->id,
                    'phone' => $phone,
                    'role' => $data->role,
                    'team_id' => $data->teamId,
                    'status' => InvitationStatus::Pending,
                    'invited_by' => $inviter->id,
                    'send_count' => 0,
                ]);

                $this->mailer->issueAndSend($invitation, $inviter, $organization->name);

                $this->audit->record(
                    AuditAction::MemberInvited,
                    subject: $invitation,
                    subjectLabel: $phone,
                    after: ['role' => $data->role->value, 'team_id' => $data->teamId],
                    actor: $inviter,
                );

                $invited[] = $invitation;
            }

            return new InvitationBatch($invited, $skipped);
        });
    }
}
