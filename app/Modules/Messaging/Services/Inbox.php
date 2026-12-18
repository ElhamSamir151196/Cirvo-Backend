<?php

namespace App\Modules\Messaging\Services;

use App\Modules\Messaging\DTOs\Viewer;
use App\Modules\Messaging\Enums\ChannelAudience;
use App\Modules\Messaging\Enums\ConversationKind;
use App\Modules\Messaging\Models\Conversation;
use App\Modules\Messaging\Models\ConversationParticipant;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * The viewer's conversation list with unread counts.
 *
 * Unread = messages of others after the viewer's last read message (by sequence). In a channel the
 * viewer never opened, messages sent before they joined the organization don't count.
 */
final class Inbox
{
    public const DEFAULT_CHANNEL = 'general';

    public function __construct(private readonly ConversationAccess $access) {}

    /**
     * @return Collection<int, Conversation> with `unread_count`, `last_read_seq` and `other` set
     */
    public function conversations(Viewer $viewer): Collection
    {
        $this->ensureDefaultChannel($viewer);

        $conversations = $this->access->visible($viewer)
            ->with(['team:id,name,slug', 'users:id,name'])
            ->get();

        $unread = $this->unreadCounts($viewer, $conversations->pluck('id')->all());
        $reads = ConversationParticipant::query()
            ->where('user_id', $viewer->user->id)
            ->whereIn('conversation_id', $conversations->pluck('id'))
            ->pluck('last_read_seq', 'conversation_id');

        return $conversations
            ->each(function (Conversation $conversation) use ($unread, $reads, $viewer): void {
                $conversation->setAttribute('unread_count', (int) ($unread[$conversation->id] ?? 0));
                $conversation->setAttribute('last_read_seq', (int) ($reads[$conversation->id] ?? 0));
                $conversation->setAttribute('other', $conversation->kind === ConversationKind::Direct
                    ? $conversation->users->firstWhere('id', '!=', $viewer->user->id)
                    : null);
            })
            ->sortBy(fn (Conversation $conversation) => [
                $conversation->kind === ConversationKind::Channel ? 0 : 1,
                $conversation->is_default ? 0 : 1,
                $conversation->kind === ConversationKind::Channel ? mb_strtolower((string) $conversation->name) : -($conversation->last_message_at?->getTimestamp() ?? 0),
            ])
            ->values();
    }

    public function unreadTotal(Viewer $viewer): int
    {
        return array_sum($this->unreadCounts($viewer, $this->access->visible($viewer)->pluck('id')->all()));
    }

    /** Marks everything up to the latest (or the given) message as read. */
    public function markRead(Viewer $viewer, Conversation $conversation, ?int $seq = null): int
    {
        $seq = min($seq ?? $conversation->last_seq, $conversation->last_seq);
        $participant = ConversationParticipant::query()->firstOrCreate(
            ['conversation_id' => $conversation->id, 'user_id' => $viewer->user->id],
        );

        if ($seq > $participant->last_read_seq) {
            $participant->update(['last_read_seq' => $seq]);
        }

        return max($seq, $participant->last_read_seq);
    }

    /** Every organization has a #general channel for everyone, created the first time messages are opened. */
    public function ensureDefaultChannel(Viewer $viewer): void
    {
        if (Conversation::query()->where('kind', ConversationKind::Channel)->where('is_default', true)->exists()) {
            return;
        }

        Cache::lock("messaging:default-channel:{$viewer->organizationId}", 10)->block(5, function (): void {
            Conversation::query()->firstOrCreate(
                ['kind' => ConversationKind::Channel, 'is_default' => true],
                ['name' => self::DEFAULT_CHANNEL, 'audience' => ChannelAudience::Everyone],
            );
        });
    }

    /**
     * @param  array<int, string>  $conversationIds
     * @return array<string, int>
     */
    private function unreadCounts(Viewer $viewer, array $conversationIds): array
    {
        if ($conversationIds === []) {
            return [];
        }

        return DB::table('messages as m')
            ->leftJoin('conversation_participants as p', fn ($join) => $join->on('p.conversation_id', '=', 'm.conversation_id')->where('p.user_id', $viewer->user->id))
            ->whereIn('m.conversation_id', $conversationIds)
            ->whereNull('m.deleted_at')
            ->where(fn ($query) => $query->whereNull('m.user_id')->orWhere('m.user_id', '!=', $viewer->user->id))
            ->where(function ($query) use ($viewer): void {
                $query->whereColumn('m.seq', '>', 'p.last_read_seq')
                    ->orWhere(function ($never) use ($viewer): void {
                        $never->whereNull('p.id');
                        if ($viewer->joinedAt !== null) {
                            $never->where('m.created_at', '>=', $viewer->joinedAt);
                        }
                    });
            })
            ->groupBy('m.conversation_id')
            ->selectRaw('m.conversation_id, count(*) as unread')
            ->pluck('unread', 'conversation_id')
            ->map(fn ($count) => (int) $count)
            ->all();
    }
}
