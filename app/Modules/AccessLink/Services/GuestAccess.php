<?php

namespace App\Modules\AccessLink\Services;

use App\Modules\AccessLink\Enums\GuestStatus;
use App\Modules\AccessLink\Exceptions\GuestNotAdmitted;
use App\Modules\AccessLink\Exceptions\LinkUnavailable;
use App\Modules\AccessLink\Models\AccessLink;
use App\Modules\AccessLink\Models\GuestSession;
use App\Modules\Organization\Enums\OrganizationStatus;
use App\Modules\Workspace\Models\Room;
use Illuminate\Http\Request;

/** The single rule for "may this guest be in the office, where, and with what?" (SRS §4.4). */
final class GuestAccess
{
    public const HEADER = 'X-Guest-Token';

    /** The running guest session behind the request's `X-Guest-Token`, whatever its approval status. */
    public function session(Request $request): GuestSession
    {
        $token = (string) $request->header(self::HEADER, '');
        $guest = $token === '' ? null : GuestSession::findByToken($token);

        if ($guest === null || $guest->expires_at->isPast()) {
            throw new LinkUnavailable;
        }

        return $guest;
    }

    /** The one room an approved guest may be in. Call inside the guest's organization (TenantContext). */
    public function room(GuestSession $guest): Room
    {
        if ($guest->status !== GuestStatus::Approved) {
            throw new GuestNotAdmitted;
        }

        $link = $guest->accessLink;
        $room = $link->room;

        if ($link->revoked_at !== null || $link->organization->status !== OrganizationStatus::Active || $room === null || ! $room->allow_guests) {
            throw new LinkUnavailable;
        }

        return $room;
    }

    /**
     * What guests of a link may use: the link's switches, limited to what the room itself allows.
     *
     * @return array<string, bool>
     */
    public static function permissions(AccessLink $link): array
    {
        $permissions = [...AccessLink::DEFAULT_GUEST_PERMISSIONS, ...($link->permissions ?? [])];
        $features = $link->room->features ?? [];

        foreach (['microphone', 'camera', 'screen_share'] as $feature) {
            $permissions[$feature] = $permissions[$feature] && ($features[$feature] ?? false);
        }

        return $permissions;
    }

    /** What the world server saw of a guest; false when it isn't a guest of this organization. */
    public function recordPresence(string $guestId, bool $left, int $heartbeatSeconds): bool
    {
        // Three missed heartbeats: they are gone, even if nobody said so.
        return GuestSession::query()->whereKey($guestId)
            ->update(['present_until' => $left ? null : now()->addSeconds(3 * $heartbeatSeconds)]) > 0;
    }

    /**
     * Guests who may be in a workspace's office right now (the world server disconnects everyone else).
     *
     * @return list<string>
     */
    public function insideIds(string $workspaceId): array
    {
        return GuestSession::query()
            ->where('status', GuestStatus::Approved)
            ->where('expires_at', '>', now())
            ->whereHas('accessLink', fn ($link) => $link->where('workspace_id', $workspaceId)->whereNull('revoked_at')
                ->whereHas('room', fn ($room) => $room->where('allow_guests', true))
                ->whereHas('organization', fn ($organization) => $organization->where('status', OrganizationStatus::Active)))
            ->pluck('id')->values()->all();
    }
}
