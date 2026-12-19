<?php

namespace App\Modules\Media\Enums;

use App\Modules\Workspace\Enums\RoomType;

/**
 * Conversations in the office (computed by the world server from where people stand):
 * - `nearby`: people standing close to each other in the hallway, a lobby or an open room.
 * - `room`: everyone inside a meeting or guest room, wherever they stand in it.
 * Focus rooms are quiet: no conversation there.
 */
enum SpaceKind: string
{
    case Nearby = 'nearby';
    case Room = 'room';

    /** Whether a conversation of this kind can happen in a room of this type (null = hallway). */
    public function allowedIn(?RoomType $type): bool
    {
        return match ($this) {
            self::Nearby => $type === null || in_array($type, [RoomType::Lobby, RoomType::Open], true),
            self::Room => in_array($type, [RoomType::Meeting, RoomType::Guest], true),
        };
    }
}
