<?php

namespace App\Modules\Member\Actions;

use App\Models\User;
use App\Modules\Audit\Enums\AuditAction;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Member\DTOs\CreateMemberData;
use App\Modules\Member\Enums\InvitationStatus;
use App\Modules\Member\Models\Invitation;
use App\Modules\Member\Support\MemberRoles;
use App\Modules\Organization\Enums\MemberStatus;
use App\Modules\Organization\Models\Organization;
use App\Modules\Organization\Models\OrganizationMember;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Creates an account and its membership without an invitation. The admin tells the person their password, so
 * they must choose their own at the first sign-in. A waiting invitation for the number is no longer needed.
 */
final class CreateMemberAction
{
    public function __construct(private readonly MemberRoles $roles, private readonly AuditLogger $audit) {}

    public function execute(Organization $organization, User $admin, CreateMemberData $data): OrganizationMember
    {
        try {
            return DB::transaction(function () use ($organization, $admin, $data): OrganizationMember {
                $user = new User(['name' => $data->name, 'phone' => $data->phone, 'password' => $data->password, 'locale' => $data->locale]);
                $user->forceFill(['must_change_password' => true])->save();

                $member = OrganizationMember::query()->create([
                    'organization_id' => $organization->id,
                    'user_id' => $user->id,
                    'team_id' => $data->teamId,
                    'status' => MemberStatus::Active,
                    'joined_at' => now(),
                ]);
                $this->roles->set($user, $organization->id, $data->role);

                Invitation::query()
                    ->where('phone', $data->phone)
                    ->where('status', InvitationStatus::Pending)
                    ->update(['status' => InvitationStatus::Revoked, 'revoked_at' => now(), 'link_token' => null]);

                $this->audit->record(AuditAction::MemberCreated, $member, $user->name, after: ['role' => $data->role->value], actor: $admin);

                return $member;
            });
        } catch (UniqueConstraintViolationException) {
            // The number was registered a moment ago.
            throw ValidationException::withMessages(['phone' => __('api.members.phone_has_account')]);
        }
    }
}
