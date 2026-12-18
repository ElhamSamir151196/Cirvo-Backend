<?php

namespace App\Modules\Member\DTOs;

use App\Modules\Organization\Enums\OrganizationRole;
use App\Shared\DTOs\DataTransferObject;

/**
 * Partial update of a membership. `changeTeam` tells "team_id was sent as null" (remove from team)
 * apart from "team_id was not sent" (keep the team).
 */
final readonly class UpdateMemberData extends DataTransferObject
{
    public function __construct(
        public ?OrganizationRole $role = null,
        public bool $changeTeam = false,
        public ?string $teamId = null,
    ) {}
}
