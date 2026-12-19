<?php

namespace App\Modules\Media\DTOs;

use App\Modules\Media\Enums\SpaceKind;

/** A verified media pass: the world server says this member is in this conversation right now. */
final readonly class MediaPass
{
    public function __construct(
        public string $userId,
        public string $organizationId,
        public string $workspaceId,
        public string $space,
        public SpaceKind $kind,
        public ?string $roomId,
    ) {}
}
