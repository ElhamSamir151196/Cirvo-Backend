<?php

namespace App\Modules\AccessLink\Actions;

use App\Modules\AccessLink\DTOs\IssuedGuest;
use App\Modules\AccessLink\Enums\AccessLinkType;
use App\Modules\AccessLink\Enums\GuestStatus;
use App\Modules\AccessLink\Exceptions\LinkFull;
use App\Modules\AccessLink\Exceptions\LinkUnavailable;
use App\Modules\AccessLink\Models\AccessLink;
use App\Modules\AccessLink\Models\GuestSession;
use App\Modules\Audit\Enums\AuditAction;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Organization\Enums\OrganizationStatus;
use App\Shared\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Someone opens a public guest link and enters a display name. They get a guest session —
 * never a user account — that is approved at once, or waits for a host when the link needs
 * approval. The participant cap is checked under a row lock so it can't be exceeded by racing joins.
 */
final class JoinAsGuestAction
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly TenantContext $tenant,
    ) {}

    public static function findUsable(string $token): AccessLink
    {
        $link = AccessLink::findByToken($token, AccessLinkType::Guest);

        if ($link === null || ! $link->isUsable() || $link->organization->status !== OrganizationStatus::Active) {
            throw new LinkUnavailable;
        }

        return $link;
    }

    public function execute(string $token, string $displayName, ?string $ipAddress): IssuedGuest
    {
        $found = AccessLink::findByToken($token, AccessLinkType::Guest) ?? throw new LinkUnavailable;

        return $this->tenant->runAs($found->organization_id, fn () => DB::transaction(function () use ($found, $displayName, $ipAddress): IssuedGuest {
            /** @var AccessLink $link */
            $link = AccessLink::query()->lockForUpdate()->findOrFail($found->id);

            if ($link->revoked_at !== null || ($link->expires_at !== null && $link->expires_at->isPast())
                || $link->organization->status !== OrganizationStatus::Active) {
                throw new LinkUnavailable;
            }

            if ($link->max_uses !== null && $link->uses_count >= $link->max_uses) {
                throw new LinkFull;
            }

            $secret = Str::random(48);
            $expiresAt = now()->addHours(GuestSession::MAX_HOURS);

            $guest = new GuestSession([
                'organization_id' => $link->organization_id,
                'access_link_id' => $link->id,
                'display_name' => $displayName,
                'status' => $link->requires_approval ? GuestStatus::Pending : GuestStatus::Approved,
                'expires_at' => $link->expires_at !== null && $link->expires_at->lt($expiresAt) ? $link->expires_at : $expiresAt,
                'ip_address' => $ipAddress,
            ]);
            $guest->forceFill(['token_hash' => AccessLink::hashToken($secret), 'last_seen_at' => now()])->save();

            $link->forceFill(['uses_count' => $link->uses_count + 1, 'last_used_at' => now()])->save();

            $this->audit->record(AuditAction::LinkUsed, $link, $link->name, after: [
                'guest' => $displayName,
                'status' => $guest->status->value,
            ], organizationId: $link->organization_id);

            return new IssuedGuest($guest, $secret);
        }));
    }
}
