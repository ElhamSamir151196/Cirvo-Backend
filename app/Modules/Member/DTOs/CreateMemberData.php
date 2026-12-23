<?php

namespace App\Modules\Member\DTOs;

use App\Modules\Organization\Enums\OrganizationRole;
use App\Shared\DTOs\DataTransferObject;

final readonly class CreateMemberData extends DataTransferObject
{
    /** @param  string  $phone  E.164 (already normalized and validated) */
    public function __construct(
        public string $name,
        public string $phone,
        public string $password,
        public OrganizationRole $role,
        public ?string $teamId,
        public string $locale,
    ) {}
}
