<?php

namespace App\Modules\Media\Services;

/** Media room names: one per conversation, unique across organizations and workspaces. */
final class MediaRooms
{
    public static function name(string $organizationId, string $workspaceId, string $space): string
    {
        return "cirvo.{$organizationId}.{$workspaceId}.{$space}";
    }
}
