<?php

namespace App\Modules\Workspace\Enums;

/** What a room is used for; clients pick an icon/illustration per type. */
enum RoomType: string
{
    case Lobby = 'lobby';
    case Open = 'open';
    case Meeting = 'meeting';
    case Focus = 'focus';
    case Guest = 'guest';
}
