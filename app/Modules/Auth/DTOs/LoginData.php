<?php

namespace App\Modules\Auth\DTOs;

use App\Shared\DTOs\DataTransferObject;

final readonly class LoginData extends DataTransferObject
{
    public function __construct(
        /** E.164 */
        public string $phone,
        public string $password,
        /** Label shown in the active sessions list, e.g. "Chrome on Windows" or "iPhone 15". */
        public string $deviceName,
        public ?string $ipAddress = null,
        public ?string $userAgent = null,
    ) {}
}
