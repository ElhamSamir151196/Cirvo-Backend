<?php

namespace App\Modules\Member\Actions;

use App\Models\User;
use App\Modules\Audit\Enums\AuditAction;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Auth\DTOs\IssuedToken;
use App\Modules\Auth\Exceptions\AccountSuspended;
use App\Modules\Auth\Exceptions\InvalidCredentials;
use App\Modules\Auth\Services\AccessTokenIssuer;
use App\Modules\Member\DTOs\AcceptInvitationData;
use App\Modules\Member\Enums\InvitationStatus;
use App\Modules\Member\Exceptions\AlreadyMember;
use App\Modules\Member\Exceptions\InvitationInvalid;
use App\Modules\Member\Models\Invitation;
use App\Modules\Member\Support\MemberRoles;
use App\Modules\Organization\Enums\MemberStatus;
use App\Modules\Organization\Models\OrganizationMember;
use App\Shared\Tenancy\OrganizationScope;
use Illuminate\Contracts\Hashing\Hasher;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Public "accept invitation" step (no sign-in needed: the secret link is the proof).
 *
 * New phone      → creates the account (the SMS link proves the person owns the phone, so it's marked verified).
 * Existing phone → the account's password is required, then a membership is added.
 * Then: membership + role + team, invitation marked accepted, audit entry, and the person is signed in.
 */
final class AcceptInvitationAction
{
    public function __construct(
        private readonly Hasher $hasher,
        private readonly MemberRoles $roles,
        private readonly AuditLogger $audit,
        private readonly AccessTokenIssuer $tokens,
    ) {}

    /** Finds a usable invitation by its link token, outside any tenant (the link carries the organization). */
    public static function findUsable(string $token): Invitation
    {
        /** @var Invitation|null $invitation */
        $invitation = Invitation::query()
            ->withoutGlobalScope(OrganizationScope::class)
            ->with('organization')
            ->where('token_hash', Invitation::hashToken($token))
            ->first();

        if ($invitation === null || ! $invitation->isUsable() || ! $invitation->organization->isActive()) {
            throw new InvitationInvalid;
        }

        return $invitation;
    }

    public function execute(AcceptInvitationData $data): IssuedToken
    {
        $user = DB::transaction(function () use ($data): User {
            $invitation = self::findUsable($data->token);

            /** @var Invitation $invitation */
            $invitation = Invitation::query()
                ->withoutGlobalScope(OrganizationScope::class)
                ->with('organization')
                ->lockForUpdate()
                ->findOrFail($invitation->id);

            if (! $invitation->isUsable()) {
                throw new InvitationInvalid;
            }

            $user = $this->resolveUser($invitation, $data);
            $organizationId = $invitation->organization_id;

            $alreadyMember = OrganizationMember::query()
                ->where('organization_id', $organizationId)
                ->where('user_id', $user->id)
                ->exists();

            if ($alreadyMember) {
                throw new AlreadyMember;
            }

            OrganizationMember::query()->create([
                'organization_id' => $organizationId,
                'user_id' => $user->id,
                'team_id' => $invitation->team_id,
                'status' => MemberStatus::Active,
                'joined_at' => now(),
            ]);

            $this->roles->set($user, $organizationId, $invitation->role);

            $invitation->forceFill([
                'status' => InvitationStatus::Accepted,
                'accepted_by' => $user->id,
                'accepted_at' => now(),
            ])->save();

            $this->audit->record(
                AuditAction::InvitationAccepted,
                subject: $invitation,
                subjectLabel: $user->name,
                after: ['role' => $invitation->role->value],
                actor: $user,
                organizationId: $organizationId,
            );

            return $user;
        });

        return $this->tokens->issue($user, $data->deviceName, $data->ipAddress, $data->userAgent);
    }

    private function resolveUser(Invitation $invitation, AcceptInvitationData $data): User
    {
        /** @var User|null $user */
        $user = User::query()->where('phone', $invitation->phone)->first();

        if ($user === null) {
            if (blank($data->name)) {
                throw ValidationException::withMessages([
                    'name' => __('validation.required', ['attribute' => __('validation.attributes.name')]),
                ]);
            }

            $user = User::query()->create([
                'name' => trim((string) $data->name),
                'phone' => $invitation->phone,
                'password' => $data->password,
                'locale' => $data->locale,
            ]);
            $user->forceFill(['phone_verified_at' => now()])->save();

            return $user;
        }

        if (! $this->hasher->check($data->password, $user->password)) {
            throw new InvalidCredentials;
        }

        if (! $user->isActive()) {
            throw new AccountSuspended;
        }

        return $user;
    }
}
