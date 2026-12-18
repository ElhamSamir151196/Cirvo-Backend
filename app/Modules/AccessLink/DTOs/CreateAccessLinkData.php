<?php

namespace App\Modules\AccessLink\DTOs;

use App\Modules\AccessLink\Enums\AccessLinkType;
use App\Shared\DTOs\DataTransferObject;
use Illuminate\Support\Carbon;

/** A validated "Create link" request. Fields that don't apply to the type are null. */
final readonly class CreateAccessLinkData extends DataTransferObject
{
    /**
     * @param  ?array<string, bool>  $permissions
     */
    public function __construct(
        public AccessLinkType $type,
        public ?string $name,
        public string $workspaceId,
        public ?string $roomId,
        public ?Carbon $expiresAt,
        public ?int $maxUses,
        public bool $requiresApproval,
        public ?array $permissions,
        public ?string $targetUserId,
        public bool $sendSms,
    ) {}
}
