<?php

namespace App\Modules\Audit\Services;

use App\Models\User;
use App\Modules\Audit\Enums\AuditAction;
use App\Modules\Audit\Models\AuditLog;
use Illuminate\Contracts\Auth\Factory as Auth;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * Single entry point for writing audit records. Call it from Actions, inside the same DB transaction
 * as the change, so a change and its audit entry are saved together or not at all.
 *
 *   $audit->record(AuditAction::MemberRoleChanged, $membership, 'Layla Mansour',
 *       before: ['role' => 'student'], after: ['role' => 'mentor']);
 *
 * The organization comes from TenantContext (BelongsToOrganization) unless given explicitly.
 */
final class AuditLogger
{
    public function __construct(
        private readonly Auth $auth,
        private readonly Request $request,
    ) {}

    /**
     * @param  array<string, mixed>|null  $before
     * @param  array<string, mixed>|null  $after
     */
    public function record(
        AuditAction $action,
        ?Model $subject = null,
        ?string $subjectLabel = null,
        ?array $before = null,
        ?array $after = null,
        ?string $reason = null,
        ?User $actor = null,
        ?string $organizationId = null,
    ): AuditLog {
        $actor ??= $this->auth->guard()->user();

        return AuditLog::query()->create(array_filter([
            'organization_id' => $organizationId,
            'actor_id' => $actor?->getKey(),
            'actor_name' => $actor?->getAttribute('name'),
            'action' => $action,
            'subject_type' => $subject?->getMorphClass(),
            'subject_id' => $subject?->getKey(),
            'subject_label' => $subjectLabel,
            'before' => $before,
            'after' => $after,
            'reason' => $reason,
            'ip_address' => $this->request->ip(),
        ], fn ($value) => $value !== null));
    }
}
