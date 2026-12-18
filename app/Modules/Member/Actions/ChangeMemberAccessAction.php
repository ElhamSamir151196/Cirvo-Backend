<?php

namespace App\Modules\Member\Actions;

use App\Models\User;
use App\Modules\Audit\Enums\AuditAction;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Member\Support\MemberRoles;
use App\Modules\Organization\Enums\MemberStatus;
use App\Modules\Organization\Models\OrganizationMember;
use Illuminate\Support\Facades\DB;

/**
 * Suspend / reactivate / remove a member, and "Revoke sessions".
 *
 * - Suspended members keep their history but can't enter this organization
 *   (ResolveOrganization only accepts active memberships). Other organizations are not affected.
 * - Removing deletes the membership and the role in this organization; the person's account stays
 *   (it may belong to other organizations) and can be invited again later.
 * - Revoking sessions signs the person out on every device (tokens are per account).
 */
final class ChangeMemberAccessAction
{
    public function __construct(
        private readonly MemberRoles $roles,
        private readonly AuditLogger $audit,
    ) {}

    public function suspend(OrganizationMember $member, User $actor, ?string $reason = null): OrganizationMember
    {
        return $this->setStatus($member, MemberStatus::Suspended, AuditAction::MemberSuspended, $actor, $reason);
    }

    public function reactivate(OrganizationMember $member, User $actor): OrganizationMember
    {
        return $this->setStatus($member, MemberStatus::Active, AuditAction::MemberReactivated, $actor, null);
    }

    public function remove(OrganizationMember $member, User $actor, ?string $reason = null): void
    {
        DB::transaction(function () use ($member, $actor, $reason): void {
            $role = $this->roles->of($member->user, $member->organization_id);
            $this->roles->remove($member->user, $member->organization_id);
            $member->delete();

            $this->audit->record(
                AuditAction::MemberRemoved, $member, $member->user->name,
                before: ['role' => $role?->value, 'team' => $member->team?->name], reason: $reason, actor: $actor,
            );
        });
    }

    public function revokeSessions(OrganizationMember $member, User $actor, ?string $reason = null): int
    {
        return DB::transaction(function () use ($member, $actor, $reason): int {
            $count = $member->user->tokens()->delete();

            $this->audit->record(
                AuditAction::MemberSessionsRevoked, $member, $member->user->name,
                after: ['sessions' => $count], reason: $reason, actor: $actor,
            );

            return $count;
        });
    }

    private function setStatus(OrganizationMember $member, MemberStatus $status, AuditAction $action, User $actor, ?string $reason): OrganizationMember
    {
        if ($member->status === $status) {
            return $member;
        }

        return DB::transaction(function () use ($member, $status, $action, $actor, $reason): OrganizationMember {
            $before = $member->status->value;
            $member->forceFill(['status' => $status])->save();

            $this->audit->record(
                $action, $member, $member->user->name,
                before: ['status' => $before], after: ['status' => $status->value], reason: $reason, actor: $actor,
            );

            return $member;
        });
    }
}
