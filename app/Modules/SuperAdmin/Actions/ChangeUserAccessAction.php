<?php

namespace App\Modules\SuperAdmin\Actions;

use App\Models\User;
use App\Modules\SuperAdmin\Enums\PlatformAuditAction;
use App\Modules\SuperAdmin\Exceptions\InvalidStatusChange;
use App\Modules\SuperAdmin\Services\PlatformAuditLogger;
use App\Shared\Enums\UserStatus;
use Illuminate\Support\Facades\DB;

/**
 * Platform-wide account control: suspend / reactivate an account, or sign it out of every device.
 *
 * A suspended account can't sign in to any company (LoginAction) and loses its current sessions.
 * Memberships and history are kept. Every change goes to the platform audit log.
 */
final class ChangeUserAccessAction
{
    public function __construct(private readonly PlatformAuditLogger $platformAudit) {}

    public function suspend(User $user, User $actor, string $reason): User
    {
        if ($user->is($actor)) {
            throw new InvalidStatusChange('api.platform.cannot_suspend_self');
        }

        return DB::transaction(function () use ($user, $actor, $reason): User {
            $locked = $this->lock($user);

            if ($locked->status !== UserStatus::Active) {
                throw new InvalidStatusChange('api.platform.user_not_active');
            }

            $locked->forceFill([
                'status' => UserStatus::Suspended,
                'suspended_at' => now(),
                'suspension_reason' => $reason,
            ])->save();
            $locked->tokens()->delete();

            $this->platformAudit->record(PlatformAuditAction::UserSuspended, $actor, target: $locked, reason: $reason);

            return $locked;
        });
    }

    public function reactivate(User $user, User $actor): User
    {
        return DB::transaction(function () use ($user, $actor): User {
            $locked = $this->lock($user);

            if ($locked->status !== UserStatus::Suspended) {
                throw new InvalidStatusChange('api.platform.user_not_suspended');
            }

            $locked->forceFill([
                'status' => UserStatus::Active,
                'suspended_at' => null,
                'suspension_reason' => null,
            ])->save();

            $this->platformAudit->record(PlatformAuditAction::UserReactivated, $actor, target: $locked);

            return $locked;
        });
    }

    /** @return int how many sessions were ended */
    public function revokeSessions(User $user, User $actor): int
    {
        return DB::transaction(function () use ($user, $actor): int {
            $count = $user->tokens()->delete();

            $this->platformAudit->record(PlatformAuditAction::UserSessionsRevoked, $actor, target: $user);

            return $count;
        });
    }

    private function lock(User $user): User
    {
        /** @var User */
        return User::query()->lockForUpdate()->findOrFail($user->id);
    }
}
