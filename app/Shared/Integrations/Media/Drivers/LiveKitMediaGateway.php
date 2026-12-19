<?php

namespace App\Shared\Integrations\Media\Drivers;

use App\Shared\Integrations\Media\Contracts\MediaGateway;
use App\Shared\Integrations\Media\Exceptions\MediaRequestFailed;
use App\Shared\Integrations\Media\MediaGrant;
use App\Shared\Integrations\Media\MediaSource;
use Firebase\JWT\JWT;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory as Http;

/**
 * LiveKit (https://docs.livekit.io). Join tokens are JWTs signed with the API secret; the server API
 * (Twirp over HTTPS) is called with a short admin token for one room.
 */
final class LiveKitMediaGateway implements MediaGateway
{
    /** LiveKit's names for the tracks of each source. */
    private const SOURCES = [
        'microphone' => ['microphone'],
        'camera' => ['camera'],
        'screen_share' => ['screen_share', 'screen_share_audio'],
    ];

    /**
     * @param  array{url?: ?string, api_key?: ?string, api_secret?: ?string, timeout?: int}  $config
     */
    public function __construct(private readonly Http $http, private readonly array $config) {}

    public function configured(): bool
    {
        return filled($this->config['url'] ?? null) && filled($this->config['api_key'] ?? null) && filled($this->config['api_secret'] ?? null);
    }

    public function serverUrl(): string
    {
        return (string) $this->config['url'];
    }

    public function token(MediaGrant $grant): string
    {
        $sources = array_values(array_unique(array_merge([], ...array_map(fn (MediaSource $source) => self::SOURCES[$source->value], $grant->sources))));

        $video = [
            'room' => $grant->room,
            'roomJoin' => true,
            'canSubscribe' => true,
            'canPublishData' => true,
            // An empty source list means "everything" to LiveKit, so nothing allowed = no publishing.
            'canPublish' => $sources !== [],
        ];
        if ($sources !== []) {
            $video['canPublishSources'] = $sources;
        }

        return $this->sign([
            'sub' => $grant->identity,
            'jti' => $grant->identity,
            'name' => $grant->name,
            'metadata' => json_encode($grant->metadata, JSON_THROW_ON_ERROR),
            'video' => $video,
        ], $grant->ttlSeconds);
    }

    public function removeParticipant(string $room, string $identity): void
    {
        $admin = $this->sign(['video' => ['room' => $room, 'roomAdmin' => true]], 60);

        try {
            $response = $this->http
                ->timeout((int) ($this->config['timeout'] ?? 10))
                ->withToken($admin)
                ->acceptJson()
                ->post($this->httpUrl().'/twirp/livekit.RoomService/RemoveParticipant', ['room' => $room, 'identity' => $identity]);
        } catch (ConnectionException $exception) {
            throw new MediaRequestFailed('LiveKit could not be reached: '.$exception->getMessage(), previous: $exception);
        }

        // Twirp "not_found": the participant (or the room) is already gone.
        if ($response->status() === 404) {
            return;
        }
        if ($response->failed()) {
            throw new MediaRequestFailed("LiveKit RemoveParticipant failed: HTTP {$response->status()}");
        }
    }

    /**
     * @param  array<string, mixed>  $claims
     */
    private function sign(array $claims, int $ttlSeconds): string
    {
        $now = time();

        return JWT::encode([
            'iss' => (string) $this->config['api_key'],
            'nbf' => $now,
            'exp' => $now + $ttlSeconds,
            ...$claims,
        ], (string) $this->config['api_secret'], 'HS256');
    }

    /** The server API lives on the same host as the WebSocket endpoint. */
    private function httpUrl(): string
    {
        return rtrim((string) preg_replace('#^ws(s?)://#', 'http$1://', $this->serverUrl()), '/');
    }
}
