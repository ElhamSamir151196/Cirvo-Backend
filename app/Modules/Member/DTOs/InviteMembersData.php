<?php

namespace App\Modules\Member\DTOs;

use App\Modules\Organization\Enums\OrganizationRole;
use App\Shared\DTOs\DataTransferObject;

final readonly class InviteMembersData extends DataTransferObject
{
    /**
     * @param  array<int, string>  $phones  E.164 numbers (already normalized and validated)
     */
    public function __construct(
        public array $phones,
        public OrganizationRole $role,
        public ?string $teamId,
    ) {}
}
