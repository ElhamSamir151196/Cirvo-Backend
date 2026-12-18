<?php

namespace App\Modules\AccessLink\Actions;

use App\Models\User;
use App\Modules\AccessLink\Enums\AccessLinkType;
use App\Modules\AccessLink\Exceptions\LinkUnavailable;
use App\Modules\AccessLink\Models\AccessLink;
use App\Modules\Organization\Enums\MemberStatus;
use App\Modules\Organization\Enums\OrganizationStatus;
use App\Modules\Organization\Models\OrganizationMember;
use App\Shared\Tenancy\TenantContext;

/**
 * A private link only tells a signed-in member where to go. It never bypasses sign-in or
 * membership (SRS §13.2): a non-member gets the same "unavailable" answer as a wrong code,
 * so the link doesn't even reveal which company it belongs to.
 */
final class ResolvePrivateLinkAction
{
    public function __construct(private readonly TenantContext $tenant) {}

    public function execute(string $code, User $user): AccessLink
    {
        $link = AccessLink::query()->withoutGlobalScopes()
            ->where('type', AccessLinkType::Private)
            ->where('code', $code)
            ->first();

        $isMember = $link !== null && OrganizationMember::query()
            ->where('organization_id', $link->organization_id)
            ->where('user_id', $user->id)
            ->where('status', MemberStatus::Active)
            ->exists();

        if (! $isMember || ! $link->isUsable() || $link->organization->status !== OrganizationStatus::Active) {
            throw new LinkUnavailable;
        }

        return $this->tenant->runAs($link->organization_id, function () use ($link): AccessLink {
            $link->forceFill(['uses_count' => $link->uses_count + 1, 'last_used_at' => now()])->save();

            return $link->load(['workspace', 'room', 'organization']);
        });
    }
}
