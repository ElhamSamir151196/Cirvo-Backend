<?php

namespace App\Modules\Media\Jobs;

use App\Shared\Integrations\Media\Contracts\MediaGateway;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/**
 * Disconnects a member from a conversation they walked away from, so nobody keeps listening to a
 * meeting after leaving the room (the client disconnects by itself; this is the server-side guarantee).
 */
final class RemoveMediaParticipant implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [5, 30];

    public function __construct(public readonly string $room, public readonly string $identity) {}

    public function handle(MediaGateway $media): void
    {
        if ($media->configured()) {
            $media->removeParticipant($this->room, $this->identity);
        }
    }
}
