<?php

namespace App\Modules\Auth\DTOs;

use App\Shared\DTOs\DataTransferObject;

final readonly class ResetPasswordData extends DataTransferObject
{
    public function __construct(
        /** E.164 */
        public string $phone,
        public string $code,
        public string $password,
        /** Sign out every device that was signed in with the old password (default true). */
        public bool $revokeOtherSessions = true,
    ) {}
}
