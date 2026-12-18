<?php

namespace App\Modules\Member\Policies;

use App\Models\User;
use App\Modules\Organization\Enums\Permission;
use App\Modules\Organization\Models\OrganizationMember;
use Illuminate\Auth\Access\Response;

/**
 * Who may change a membership (role, team, status, removal, sessions).
 * Runs inside the organization context, so Spatie checks the actor's permission in THIS organization.
 *
 * Rules: needs members.manage; nobody changes their own membership (prevents an admin locking
 * themself out); the organization owner is protected, so an organization always keeps one admin.
 */
final class MemberPolicy
{
    public function manage(User $actor, OrganizationMember $member): Response
    {
        if (! $actor->hasPermissionTo(Permission::MembersManage->value)) {
            return Response::deny(__('api.errors.forbidden'));
        }

        if ($member->user_id === $actor->id) {
            return Response::deny(__('api.members.cannot_manage_self'), 'cannot_manage_self');
        }

        if ($member->user_id === $member->organization->owner_id) {
            return Response::deny(__('api.members.cannot_manage_owner'), 'cannot_manage_owner');
        }

        return Response::allow();
    }
}
