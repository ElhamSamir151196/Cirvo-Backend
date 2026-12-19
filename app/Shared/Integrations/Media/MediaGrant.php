<?php

namespace App\Shared\Integrations\Media;

/** What one participant may do in one media room. */
final readonly class MediaGrant
{
    /**
     * @param  list<MediaSource>  $sources  what the participant may publish (empty = listen and watch only)
     * @param  array<string, mixed>  $metadata  shown to the other participants
     */
    public function __construct(
        public string $room,
        public string $identity,
        public string $name,
        public array $sources,
        public int $ttlSeconds,
        public array $metadata = [],
    ) {}
}
