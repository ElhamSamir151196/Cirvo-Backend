<?php

namespace App\Modules\Organization\DTOs;

use App\Modules\Organization\Models\OrganizationMember;
use App\Shared\DTOs\DataTransferObject;

/** A membership together with the role and permissions the user has in that organization. */
final readonly class MembershipAccess extends DataTransferObject
{
    /**
     * @param  array<int, string>  $permissions
     */
    public function __construct(
        public OrganizationMember $membership,
        public ?string $role,
        public array $permissions,
    ) {}
}
