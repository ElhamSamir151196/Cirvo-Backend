<?php

namespace App\Modules\SuperAdmin\Services;

use App\Models\User;
use App\Modules\Organization\Models\Organization;
use App\Modules\SuperAdmin\Enums\PlatformAuditAction;
use App\Modules\SuperAdmin\Models\PlatformAuditLog;
use Illuminate\Http\Request;

/**
 * Writes platform_audit_logs entries:
 *
 *   $platformAudit->record(PlatformAuditAction::OrganizationSuspended, $actor, organization: $org, reason: 'Unpaid');
 */
final class PlatformAuditLogger
{
    public function __construct(private readonly Request $request) {}

    public function record(
        PlatformAuditAction $action,
        User $actor,
        ?Organization $organization = null,
        ?User $target = null,
        ?string $reason = null,
    ): PlatformAuditLog {
        return PlatformAuditLog::query()->create([
            'actor_id' => $actor->id,
            'actor_name' => $actor->name,
            'action' => $action,
            'organization_id' => $organization?->id,
            'target_user_id' => $target?->id,
            'subject_label' => $target?->name ?? $organization?->name,
            'reason' => $reason,
            'ip_address' => $this->request->ip(),
        ]);
    }
}
