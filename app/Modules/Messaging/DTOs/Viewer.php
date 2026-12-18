<?php

namespace App\Modules\Messaging\DTOs;

use App\Models\User;
use App\Modules\Organization\Enums\OrganizationRole;
use Carbon\CarbonInterface;

/** The signed-in member, as messaging needs them: role, team and whether they moderate. */
final readonly class Viewer
{
    public function __construct(
        public User $user,
        public string $organizationId,
        public ?OrganizationRole $role,
        public ?string $teamId,
        public bool $canManage,
        public ?CarbonInterface $joinedAt,
    ) {}
}
