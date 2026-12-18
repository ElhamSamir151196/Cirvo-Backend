<?php

namespace App\Modules\Messaging\Actions;

use App\Modules\Messaging\DTOs\Viewer;
use App\Modules\Messaging\Enums\ConversationKind;
use App\Modules\Messaging\Exceptions\RecipientUnavailable;
use App\Modules\Messaging\Models\Conversation;
use App\Modules\Messaging\Models\ConversationParticipant;
use App\Modules\Organization\Enums\MemberStatus;
use App\Modules\Organization\Models\OrganizationMember;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/** Finds or opens the direct conversation between the viewer and another active member. */
final class StartDirectAction
{
    public function execute(Viewer $viewer, string $userId): Conversation
    {
        $isMember = OrganizationMember::query()
            ->where('user_id', $userId)
            ->where('status', MemberStatus::Active)
            ->exists();

        if ($userId === $viewer->user->id || ! $isMember) {
            throw new RecipientUnavailable;
        }

        $ids = [$viewer->user->id, $userId];
        sort($ids);
        $key = implode(':', $ids);

        $existing = Conversation::query()->where('direct_key', $key)->first();
        if ($existing !== null) {
            return $existing;
        }

        try {
            return DB::transaction(function () use ($key, $ids, $viewer): Conversation {
                $conversation = Conversation::query()->create([
                    'kind' => ConversationKind::Direct,
                    'direct_key' => $key,
                    'created_by' => $viewer->user->id,
                ]);

                foreach ($ids as $id) {
                    ConversationParticipant::query()->create(['conversation_id' => $conversation->id, 'user_id' => $id]);
                }

                return $conversation;
            });
        } catch (UniqueConstraintViolationException) {
            // Both members opened the conversation at the same moment.
            return Conversation::query()->where('direct_key', $key)->firstOrFail();
        }
    }
}
