<?php

namespace App\Modules\Media\Actions;

use App\Models\User;
use App\Modules\Media\DTOs\MediaPass;
use App\Modules\Media\Exceptions\InvalidMediaPass;
use App\Modules\Media\Exceptions\MediaUnavailable;
use App\Modules\Media\Services\MediaRooms;
use App\Modules\Member\Support\MemberRoles;
use App\Modules\Workspace\Models\Room;
use App\Modules\Workspace\Models\Workspace;
use App\Modules\Workspace\Services\RoomAccess;
use App\Shared\Integrations\Media\Contracts\MediaGateway;
use App\Shared\Integrations\Media\MediaGrant;
use App\Shared\Integrations\Media\MediaSource;
use Illuminate\Support\Carbon;

/**
 * Turns a media pass into a join token for the media server. The pass proves where the member stands;
 * this checks again that it is theirs, in this organization, and that they may be in that room, and
 * takes what they may publish from the room's media settings (Rooms → Access rules).
 */
final class IssueMediaTokenAction
{
    /** The hallway has no settings of its own: talking and camera, no screen sharing. */
    public const HALLWAY_FEATURES = ['microphone' => true, 'camera' => true, 'screen_share' => false];

    public function __construct(
        private readonly MediaGateway $media,
        private readonly RoomAccess $access,
        private readonly MemberRoles $roles,
    ) {}

    /**
     * @return array{url: string, token: string, room: string, identity: string, space: string, kind: string, expires_at: string, allowed: array{microphone: bool, camera: bool, screen_share: bool}}
     */
    public function execute(User $user, string $organizationId, MediaPass $pass): array
    {
        if (! $this->media->configured()) {
            throw new MediaUnavailable;
        }

        if ($pass->userId !== $user->id || $pass->organizationId !== $organizationId) {
            throw new InvalidMediaPass;
        }

        // Inside the current organization only (tenant scope).
        $workspace = Workspace::query()->find($pass->workspaceId);
        $room = $pass->roomId === null ? null : Room::query()->where('workspace_id', $workspace?->id)->find($pass->roomId);

        if ($workspace === null
            || ($pass->roomId !== null && $room === null)
            || ! $pass->kind->allowedIn($room?->type)
            || ($room !== null && ! $this->access->canEnter($user, $room))) {
            throw new InvalidMediaPass;
        }

        return $this->grant($user->id, $user->name, $this->roles->of($user, $organizationId)?->value, $pass, $room === null ? self::HALLWAY_FEATURES : $room->features);
    }

    /**
     * The same for a guest (no account): only in their link's room, with what the link and the room allow.
     *
     * @param  array<string, bool>  $permissions
     * @return array{url: string, token: string, room: string, identity: string, space: string, kind: string, expires_at: string, allowed: array{microphone: bool, camera: bool, screen_share: bool}}
     */
    public function forGuest(string $guestId, string $name, Room $room, string $organizationId, array $permissions, Carbon $until, MediaPass $pass): array
    {
        if (! $this->media->configured()) {
            throw new MediaUnavailable;
        }

        if ($pass->userId !== $guestId || $pass->organizationId !== $organizationId || $pass->workspaceId !== $room->workspace_id
            || $pass->roomId !== $room->id || ! $pass->kind->allowedIn($room->type)) {
            throw new InvalidMediaPass;
        }

        return $this->grant($guestId, $name, 'guest', $pass, $permissions, max(1, (int) Carbon::now()->diffInSeconds($until)));
    }

    /**
     * @param  array<string, bool>  $features
     * @return array{url: string, token: string, room: string, identity: string, space: string, kind: string, expires_at: string, allowed: array{microphone: bool, camera: bool, screen_share: bool}}
     */
    private function grant(string $identity, string $displayName, ?string $role, MediaPass $pass, array $features, int $maxTtl = PHP_INT_MAX): array
    {
        $allowed = [
            'microphone' => (bool) ($features['microphone'] ?? false),
            'camera' => (bool) ($features['camera'] ?? false),
            'screen_share' => (bool) ($features['screen_share'] ?? false),
        ];

        $ttl = min((int) config('media.token_ttl_seconds', 900), $maxTtl);
        $name = MediaRooms::name($pass->organizationId, $pass->workspaceId, $pass->space);

        $token = $this->media->token(new MediaGrant(
            room: $name,
            identity: $identity,
            name: $displayName,
            sources: array_values(array_map(fn (string $source) => MediaSource::from($source), array_keys(array_filter($allowed)))),
            ttlSeconds: $ttl,
            metadata: ['role' => $role],
        ));

        return [
            'url' => $this->media->serverUrl(),
            'token' => $token,
            'room' => $name,
            'identity' => $identity,
            'space' => $pass->space,
            'kind' => $pass->kind->value,
            'expires_at' => Carbon::now()->addSeconds($ttl)->toIso8601ZuluString(),
            'allowed' => $allowed,
        ];
    }
}
