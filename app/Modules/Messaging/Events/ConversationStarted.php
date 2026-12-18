<?php

namespace App\Modules\Messaging\Events;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Someone wrote to a member for the first time: sent on `private-users.{id}` as `conversation.started`
 * so the recipient's app adds the conversation and subscribes to it.
 */
final class ConversationStarted implements ShouldBroadcast, ShouldDispatchAfterCommit
{
    use Dispatchable, InteractsWithSockets;

    public function __construct(
        public readonly string $recipientId,
        public readonly string $conversationId,
    ) {}

    /** @return array<int, PrivateChannel> */
    public function broadcastOn(): array
    {
        return [new PrivateChannel("users.{$this->recipientId}")];
    }

    public function broadcastAs(): string
    {
        return 'conversation.started';
    }

    /** @return array<string, string> */
    public function broadcastWith(): array
    {
        return ['conversation_id' => $this->conversationId];
    }
}
