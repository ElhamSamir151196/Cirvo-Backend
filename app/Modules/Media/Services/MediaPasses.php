<?php

namespace App\Modules\Media\Services;

use App\Modules\Media\DTOs\MediaPass;
use App\Modules\Media\Enums\SpaceKind;
use App\Modules\Media\Exceptions\InvalidMediaPass;
use App\Modules\World\Exceptions\WorldUnavailable;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use Throwable;

/**
 * Verifies media passes: short JWTs (HS256) the world server signs with the shared WORLD_TICKET_SECRET
 * when a member joins a conversation. The pass is the proof of WHERE the member stands, which only
 * the world server knows.
 */
final class MediaPasses
{
    public const ISSUER = 'cirvo-world';

    public const AUDIENCE = 'cirvo-api';

    /** `near-{uuid}` or `room-{room id}`. */
    public const SPACE_PATTERN = '/^(near|room)-[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/';

    public function verify(string $token): MediaPass
    {
        $secret = (string) config('services.world.ticket_secret');
        if ($secret === '') {
            throw new WorldUnavailable;
        }

        try {
            $claims = (array) JWT::decode($token, new Key($secret, 'HS256'));
        } catch (Throwable) {
            throw new InvalidMediaPass;
        }

        $kind = SpaceKind::tryFrom((string) ($claims['kind'] ?? ''));
        $space = (string) ($claims['space'] ?? '');
        $room = $claims['room'] ?? null;

        $valid = ($claims['iss'] ?? null) === self::ISSUER
            && ($claims['aud'] ?? null) === self::AUDIENCE
            && is_string($claims['sub'] ?? null) && is_string($claims['org'] ?? null) && is_string($claims['ws'] ?? null)
            && $kind !== null
            && preg_match(self::SPACE_PATTERN, $space) === 1
            && ($room === null || is_string($room))
            // A room conversation is the room itself.
            && ($kind !== SpaceKind::Room || ($room !== null && $space === 'room-'.$room));

        if (! $valid) {
            throw new InvalidMediaPass;
        }

        return new MediaPass($claims['sub'], $claims['org'], $claims['ws'], $space, $kind, $room);
    }
}
