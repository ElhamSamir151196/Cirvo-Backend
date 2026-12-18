<?php

namespace App\Modules\Messaging\Actions;

use App\Modules\Messaging\DTOs\Viewer;
use App\Modules\Messaging\Enums\ConversationKind;
use App\Modules\Messaging\Events\ConversationStarted;
use App\Modules\Messaging\Events\MessageBroadcast;
use App\Modules\Messaging\Http\Resources\MessageResource;
use App\Modules\Messaging\Models\Conversation;
use App\Modules\Messaging\Models\ConversationParticipant;
use App\Modules\Messaging\Models\Message;
use App\Modules\Messaging\Services\Inbox;
use Illuminate\Support\Facades\DB;

/**
 * Stores a message with the conversation's next sequence number (the conversation row is locked, so
 * two senders never get the same number), marks it read for the sender and broadcasts it.
 * Sending again with the same `client_id` returns the stored message instead of a duplicate.
 */
final class SendMessageAction
{
    public function __construct(private readonly Inbox $inbox) {}

    /**
     * @return array{0: Message, 1: bool} the message and whether it was created now
     */
    public function execute(Viewer $viewer, Conversation $conversation, string $body, ?string $clientId = null): array
    {
        if ($clientId !== null) {
            $existing = Message::query()->where('user_id', $viewer->user->id)->where('client_id', $clientId)->first();
            if ($existing !== null) {
                return [$existing->load('author:id,name'), false];
            }
        }

        $message = DB::transaction(function () use ($viewer, $conversation, $body, $clientId): Message {
            $locked = Conversation::query()->whereKey($conversation->id)->lockForUpdate()->firstOrFail();
            $seq = $locked->last_seq + 1;

            $message = Message::query()->create([
                'conversation_id' => $locked->id,
                'seq' => $seq,
                'user_id' => $viewer->user->id,
                'body' => $body,
                'client_id' => $clientId,
            ]);

            $locked->forceFill(['last_seq' => $seq, 'last_message_at' => $message->created_at])->save();
            $conversation->setRawAttributes($locked->getAttributes(), true);
            $this->inbox->markRead($viewer, $locked, $seq);

            return $message;
        });

        $message->setRelation('author', $viewer->user);
        MessageBroadcast::dispatch($conversation->id, MessageBroadcast::SENT, (new MessageResource($message))->resolve());

        if ($conversation->kind === ConversationKind::Direct && $message->seq === 1) {
            ConversationParticipant::query()
                ->where('conversation_id', $conversation->id)
                ->where('user_id', '!=', $viewer->user->id)
                ->pluck('user_id')
                ->each(fn (string $recipient) => ConversationStarted::dispatch($recipient, $conversation->id));
        }

        return [$message, true];
    }
}
