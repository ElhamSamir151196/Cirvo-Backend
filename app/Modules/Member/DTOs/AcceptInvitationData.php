<?php

namespace App\Modules\Member\DTOs;

use App\Shared\DTOs\DataTransferObject;

/**
 * Accepting an invitation link.
 * - New phone: `name` + `password` create the account.
 * - Phone that already has an account: `password` must be that account's password (proves it's them).
 */
final readonly class AcceptInvitationData extends DataTransferObject
{
    public function __construct(
        public string $token,
        public string $password,
        public ?string $name,
        public string $deviceName,
        public ?string $ipAddress,
        public ?string $userAgent,
        public string $locale,
    ) {}
}
