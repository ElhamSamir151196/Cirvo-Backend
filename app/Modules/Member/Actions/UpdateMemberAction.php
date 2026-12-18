<?php

namespace App\Modules\Member\Actions;

use App\Models\User;
use App\Modules\Audit\Enums\AuditAction;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Member\DTOs\UpdateMemberData;
use App\Modules\Member\Support\MemberRoles;
use App\Modules\Organization\Models\OrganizationMember;
use Illuminate\Support\Facades\DB;

/** Changes a member's role and/or team (Members table dropdowns). Each real change is audited. */
final class UpdateMemberAction
{
    public function __construct(
        private readonly MemberRoles $roles,
        private readonly AuditLogger $audit,
    ) {}

    public function execute(OrganizationMember $member, UpdateMemberData $data, User $actor): OrganizationMember
    {
        DB::transaction(function () use ($member, $data, $actor): void {
            $current = $this->roles->of($member->user, $member->organization_id);

            if ($data->role !== null && $data->role !== $current) {
                $this->roles->set($member->user, $member->organization_id, $data->role);

                $this->audit->record(
                    AuditAction::MemberRoleChanged, $member, $member->user->name,
                    before: ['role' => $current?->value], after: ['role' => $data->role->value], actor: $actor,
                );
            }

            if ($data->changeTeam && $data->teamId !== $member->team_id) {
                $before = $member->team?->name;
                $member->forceFill(['team_id' => $data->teamId])->save();
                $member->load('team');

                $this->audit->record(
                    AuditAction::MemberTeamChanged, $member, $member->user->name,
                    before: ['team' => $before], after: ['team' => $member->team?->name], actor: $actor,
                );
            }
        });

        return $member;
    }
}
