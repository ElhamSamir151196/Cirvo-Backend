<?php

namespace App\Modules\Organization\Services;

use App\Models\User;
use App\Modules\Organization\DTOs\MembershipAccess;
use App\Modules\Organization\Models\OrganizationMember;
use App\Modules\Organization\Support\PermissionTeam;
use Illuminate\Support\Collection;

/**
 * Builds "what can this user do in each of their organizations" for the login / me responses.
 */
final class MembershipAccessService
{
    /**
     * @return Collection<int, MembershipAccess>
     */
    public function forUser(User $user): Collection
    {
        $memberships = $user->memberships()->with('organization')->oldest()->get();

        return $memberships->map(fn (OrganizationMember $membership) => $this->forMembership($user, $membership));
    }

    public function forMembership(User $user, OrganizationMember $membership): MembershipAccess
    {
        return PermissionTeam::run($membership->organization_id, fn () => new MembershipAccess(
            membership: $membership,
            role: $user->getRoleNames()->first(),
            permissions: $user->getAllPermissions()->pluck('name')->sort()->values()->all(),
        ), $user);
    }
}
