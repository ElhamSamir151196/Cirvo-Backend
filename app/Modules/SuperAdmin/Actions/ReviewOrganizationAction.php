<?php

namespace App\Modules\SuperAdmin\Actions;

use App\Models\User;
use App\Modules\Organization\Enums\OrganizationStatus;
use App\Modules\Organization\Models\Organization;
use App\Modules\SuperAdmin\Enums\PlatformAuditAction;
use App\Modules\SuperAdmin\Exceptions\OrganizationNotPending;
use App\Modules\SuperAdmin\Services\PlatformAuditLogger;
use App\Modules\Workspace\Services\WorkspaceService;
use App\Shared\Integrations\Sms\Jobs\SendSmsJob;
use App\Shared\Integrations\Sms\SmsMessage;
use Illuminate\Support\Facades\DB;

/**
 * Approves or rejects a self-registered company, then tells its admin by SMS.
 * The row is locked while reviewing so two admins can't review the same company at once.
 * An approved company gets its first office (default workspace + Lobby) in the same transaction.
 * The decision is recorded in the platform audit log.
 */
final class ReviewOrganizationAction
{
    public function __construct(
        private readonly WorkspaceService $workspaces,
        private readonly PlatformAuditLogger $platformAudit,
    ) {}

    public function approve(Organization $organization, User $reviewer): Organization
    {
        return $this->review($organization, $reviewer, OrganizationStatus::Active, null);
    }

    public function reject(Organization $organization, User $reviewer, string $reason): Organization
    {
        return $this->review($organization, $reviewer, OrganizationStatus::Rejected, $reason);
    }

    private function review(Organization $organization, User $reviewer, OrganizationStatus $decision, ?string $reason): Organization
    {
        $organization = DB::transaction(function () use ($organization, $reviewer, $decision, $reason): Organization {
            /** @var Organization $locked */
            $locked = Organization::query()->lockForUpdate()->findOrFail($organization->id);

            if ($locked->status !== OrganizationStatus::Pending) {
                throw new OrganizationNotPending;
            }

            $locked->forceFill([
                'status' => $decision,
                'reviewed_by' => $reviewer->id,
                'approved_at' => $decision === OrganizationStatus::Active ? now() : null,
                'rejected_at' => $decision === OrganizationStatus::Rejected ? now() : null,
                'rejection_reason' => $reason,
            ])->save();

            if ($decision === OrganizationStatus::Active) {
                $this->workspaces->provisionDefault($locked, $reviewer);
            }

            $this->platformAudit->record(
                $decision === OrganizationStatus::Active ? PlatformAuditAction::OrganizationApproved : PlatformAuditAction::OrganizationRejected,
                $reviewer,
                organization: $locked,
                reason: $reason,
            );

            return $locked->load('owner');
        });

        if ($organization->owner !== null) {
            $key = $decision === OrganizationStatus::Active ? 'sms.organization_approved' : 'sms.organization_rejected';

            SendSmsJob::dispatch(new SmsMessage(
                $organization->owner->phone,
                __($key, ['name' => $organization->name], $organization->owner->locale),
            ));
        }

        return $organization;
    }
}
