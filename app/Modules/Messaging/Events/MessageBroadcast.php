<?php

namespace App\Modules\Messaging\Events;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * A message was sent, edited or deleted. Sent on `private-conversations.{id}` as `message.sent` or
 * `message.updated`, with the message as the API returns it (plain data: queued broadcasts run outside
 * the tenant, so no models are serialized).
 */
final class MessageBroadcast implements ShouldBroadcast, ShouldDispatchAfterCommit
{
    use Dispatchable, InteractsWithSockets;

    public const SENT = 'message.sent';

    public const UPDATED = 'message.updated';

    /**
     * @param  array<string, mixed>  $message
     */
    public function __construct(
        public readonly string $conversationId,
        public readonly string $type,
        public readonly array $message,
    ) {}

    /** @return array<int, PrivateChannel> */
    public function broadcastOn(): array
    {
        return [new PrivateChannel("conversations.{$this->conversationId}")];
    }

    public function broadcastAs(): string
    {
        return $this->type;
    }

    /** @return array<string, mixed> */
    public function broadcastWith(): array
    {
        return ['message' => $this->message];
    }
}
