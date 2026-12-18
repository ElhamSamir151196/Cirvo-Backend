<?php

namespace App\Modules\Member\Support;

use App\Modules\Organization\Models\OrganizationMember;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/** Builds membership queries for the current organization and attaches roles without N+1. */
final class MemberQuery
{
    public function __construct(private readonly MemberRoles $roles) {}

    /** @return Builder<OrganizationMember> */
    public function forOrganization(string $organizationId): Builder
    {
        return OrganizationMember::query()
            ->select('organization_members.*')
            ->join('users', 'users.id', '=', 'organization_members.user_id')
            ->where('organization_members.organization_id', $organizationId)
            ->with(['user', 'team', 'organization']);
    }

    /**
     * Sets `role_name` on each membership with one query.
     *
     * @param  Collection<int, OrganizationMember>  $members
     */
    public function withRoles(Collection $members): void
    {
        $first = $members->first();

        if ($first === null) {
            return;
        }

        $roles = $this->roles->forUsers($first->organization_id, $members->pluck('user_id')->all());

        $members->each(fn (OrganizationMember $member) => $member->setAttribute('role_name', $roles[$member->user_id] ?? null));
    }

    /**
     * Header counters: members per role, pending invitations, teams.
     *
     * @return array<string, int>
     */
    public function counts(string $organizationId, int $pendingInvitations, int $teams): array
    {
        $byRole = $this->roles->countByRole($organizationId);

        return [
            'all' => array_sum($byRole),
            'admins' => $byRole['admin'] ?? 0,
            'mentors' => $byRole['mentor'] ?? 0,
            'students' => $byRole['student'] ?? 0,
            'pending_invitations' => $pendingInvitations,
            'teams' => $teams,
        ];
    }
}
