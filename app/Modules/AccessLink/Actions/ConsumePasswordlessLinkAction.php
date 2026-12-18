<?php

namespace App\Modules\AccessLink\Actions;

use App\Modules\AccessLink\Enums\AccessLinkType;
use App\Modules\AccessLink\Exceptions\LinkUnavailable;
use App\Modules\AccessLink\Models\AccessLink;
use App\Modules\Audit\Enums\AuditAction;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Auth\DTOs\IssuedToken;
use App\Modules\Auth\Services\AccessTokenIssuer;
use App\Modules\Organization\Enums\MemberStatus;
use App\Modules\Organization\Enums\OrganizationStatus;
use App\Modules\Organization\Models\OrganizationMember;
use App\Shared\Enums\UserStatus;
use App\Shared\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;

/**
 * Signs in the one member a passwordless link was made for (SRS §4.3, §12): the link must be
 * active (not revoked, expired or used), and the member must still be active in the organization.
 * The link is marked used in the same locked transaction, so it can never be used twice.
 */
final class ConsumePasswordlessLinkAction
{
    public function __construct(
        private readonly AccessTokenIssuer $tokens,
        private readonly AuditLogger $audit,
        private readonly TenantContext $tenant,
    ) {}

    /**
     * @return array{0: IssuedToken, 1: AccessLink}
     */
    public function execute(string $token, string $deviceName, ?string $ipAddress, ?string $userAgent): array
    {
        $found = AccessLink::findByToken($token, AccessLinkType::Passwordless) ?? throw new LinkUnavailable;

        return $this->tenant->runAs($found->organization_id, fn () => DB::transaction(function () use ($found, $deviceName, $ipAddress, $userAgent): array {
            /** @var AccessLink $link */
            $link = AccessLink::query()->lockForUpdate()->findOrFail($found->id);
            $user = $link->targetUser;

            $isMember = $user !== null && OrganizationMember::query()
                ->where('organization_id', $link->organization_id)
                ->where('user_id', $user->id)
                ->where('status', MemberStatus::Active)
                ->exists();

            if (! $link->isUsable() || ! $isMember || $user->status !== UserStatus::Active
                || $link->organization->status !== OrganizationStatus::Active) {
                throw new LinkUnavailable;
            }

            $link->forceFill(['uses_count' => $link->uses_count + 1, 'last_used_at' => now()])->save();
            $issued = $this->tokens->issue($user, $deviceName, $ipAddress, $userAgent);

            $this->audit->record(AuditAction::LinkUsed, $link, $link->name, after: ['by' => $user->name], actor: $user, organizationId: $link->organization_id);

            return [$issued, $link->load(['workspace', 'room', 'organization'])];
        }));
    }
}
