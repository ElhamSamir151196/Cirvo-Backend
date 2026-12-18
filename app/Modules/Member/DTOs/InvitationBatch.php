<?php

namespace App\Modules\Member\DTOs;

use App\Modules\Member\Models\Invitation;
use App\Shared\DTOs\DataTransferObject;

/** Result of a bulk invite: who got an SMS and which numbers were skipped (and why). */
final readonly class InvitationBatch extends DataTransferObject
{
    /**
     * @param  array<int, Invitation>  $invited
     * @param  array<int, array{phone: string, reason: string}>  $skipped
     */
    public function __construct(
        public array $invited,
        public array $skipped,
    ) {}
}
