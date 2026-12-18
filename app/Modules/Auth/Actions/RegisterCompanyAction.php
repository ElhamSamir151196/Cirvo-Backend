<?php

namespace App\Modules\Auth\Actions;

use App\Models\User;
use App\Modules\Auth\DTOs\RegisterCompanyData;
use App\Modules\Organization\Enums\MemberStatus;
use App\Modules\Organization\Enums\OrganizationRole;
use App\Modules\Organization\Enums\OrganizationStatus;
use App\Modules\Organization\Models\Organization;
use App\Modules\Organization\Support\PermissionTeam;
use App\Shared\Enums\UserStatus;
use Illuminate\Support\Facades\DB;

/**
 * Self-serve company registration (design: "Register your company").
 *
 * Creates, in one transaction: the admin user, the organization in "pending" status,
 * the membership, and the admin role inside that organization.
 * The admin can sign in only after a platform super admin approves the organization.
 */
final class RegisterCompanyAction
{
    public function execute(RegisterCompanyData $data): Organization
    {
        return DB::transaction(function () use ($data): Organization {
            $user = User::query()->create([
                'name' => $data->adminName,
                'phone' => $data->phone,
                'password' => $data->password,
                'locale' => $data->locale,
                'status' => UserStatus::Active,
            ]);

            $organization = Organization::query()->create([
                'name' => $data->companyName,
                'status' => OrganizationStatus::Pending,
                'expected_students' => $data->expectedStudents,
                'locale' => $data->locale,
                'owner_id' => $user->id,
                'terms_accepted_at' => now(),
            ]);

            $organization->memberships()->create([
                'user_id' => $user->id,
                'status' => MemberStatus::Active,
                'joined_at' => now(),
            ]);

            PermissionTeam::run(
                $organization->id,
                fn () => $user->assignRole(OrganizationRole::Admin->value),
                $user,
            );

            return $organization;
        });
    }
}
