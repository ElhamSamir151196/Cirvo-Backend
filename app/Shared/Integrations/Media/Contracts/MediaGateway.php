<?php

namespace App\Shared\Integrations\Media\Contracts;

use App\Shared\Integrations\Media\Exceptions\MediaRequestFailed;
use App\Shared\Integrations\Media\MediaGrant;

/**
 * Strategy interface for the real-time audio / video provider.
 *
 * Business code depends only on this interface; the concrete provider is chosen by MediaManager
 * from config('media.default'). Clients connect to `serverUrl()` with the token.
 */
interface MediaGateway
{
    /** False until the provider's credentials are set. */
    public function configured(): bool;

    /** Where clients connect (for LiveKit a wss:// URL). */
    public function serverUrl(): string;

    /** A signed join token for one participant in one room. */
    public function token(MediaGrant $grant): string;

    /**
     * Disconnects a participant from a room (they left the conversation in the office).
     * Not being in the room is not an error.
     *
     * @throws MediaRequestFailed
     */
    public function removeParticipant(string $room, string $identity): void;
}
