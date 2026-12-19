<?php

namespace App\Modules\SuperAdmin\Actions;

use App\Models\User;
use App\Modules\Organization\Enums\OrganizationStatus;
use App\Modules\Organization\Models\Organization;
use App\Modules\SuperAdmin\Enums\PlatformAuditAction;
use App\Modules\SuperAdmin\Exceptions\InvalidStatusChange;
use App\Modules\SuperAdmin\Services\PlatformAuditLogger;
use App\Shared\Integrations\Sms\Jobs\SendSmsJob;
use App\Shared\Integrations\Sms\SmsMessage;
use Illuminate\Support\Facades\DB;

/**
 * Suspend / reactivate an approved company.
 *
 * While suspended, no member can sign in or call organization endpoints (LoginAction and
 * ResolveOrganization only accept active companies); data is kept untouched.
 * The owner is told by SMS and the change is recorded in the platform audit log.
 */
final class ChangeOrganizationStatusAction
{
    public function __construct(private readonly PlatformAuditLogger $platformAudit) {}

    public function suspend(Organization $organization, User $actor, string $reason): Organization
    {
        return $this->change($organization, $actor, OrganizationStatus::Active, OrganizationStatus::Suspended, $reason);
    }

    public function reactivate(Organization $organization, User $actor): Organization
    {
        return $this->change($organization, $actor, OrganizationStatus::Suspended, OrganizationStatus::Active, null);
    }

    private function change(Organization $organization, User $actor, OrganizationStatus $from, OrganizationStatus $to, ?string $reason): Organization
    {
        $organization = DB::transaction(function () use ($organization, $actor, $from, $to, $reason): Organization {
            /** @var Organization $locked */
            $locked = Organization::query()->lockForUpdate()->findOrFail($organization->id);

            if ($locked->status !== $from) {
                throw new InvalidStatusChange($to === OrganizationStatus::Suspended
                    ? 'api.platform.organization_not_active'
                    : 'api.platform.organization_not_suspended');
            }

            $suspending = $to === OrganizationStatus::Suspended;

            $locked->forceFill([
                'status' => $to,
                'suspended_at' => $suspending ? now() : null,
                'suspension_reason' => $suspending ? $reason : null,
            ])->save();

            $this->platformAudit->record(
                $suspending ? PlatformAuditAction::OrganizationSuspended : PlatformAuditAction::OrganizationReactivated,
                $actor,
                organization: $locked,
                reason: $reason,
            );

            return $locked->load('owner');
        });

        if ($organization->owner !== null) {
            $key = $to === OrganizationStatus::Suspended ? 'sms.organization_suspended' : 'sms.organization_reactivated';

            SendSmsJob::dispatch(new SmsMessage(
                $organization->owner->phone,
                __($key, ['name' => $organization->name], $organization->owner->locale),
            ));
        }

        return $organization;
    }
}
