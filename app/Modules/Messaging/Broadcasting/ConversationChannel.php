<?php

namespace App\Modules\Messaging\Broadcasting;

use App\Models\User;
use App\Modules\Messaging\Models\Conversation;
use App\Modules\Messaging\Services\ConversationAccess;
use App\Shared\Tenancy\TenantContext;

/**
 * `private-conversations.{id}`: only the conversation's readers may listen. The organization comes from
 * the X-Organization header of the auth request, as for every API call.
 */
final class ConversationChannel
{
    public function __construct(
        private readonly ConversationAccess $access,
        private readonly TenantContext $tenant,
    ) {}

    public function join(User $user, string $conversationId): bool
    {
        $organizationId = $this->tenant->id();
        $conversation = $organizationId === null ? null : Conversation::query()->find($conversationId);
        $viewer = $conversation === null ? null : $this->access->viewer($user, $organizationId);

        return $viewer !== null && $this->access->canRead($viewer, $conversation);
    }
}
