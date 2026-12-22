<?php

namespace App\Modules\World\Services;

use App\Models\User;
use App\Modules\Organization\Enums\OrganizationRole;
use App\Modules\Workspace\Models\Workspace;
use App\Modules\World\Exceptions\WorldUnavailable;
use Firebase\JWT\JWT;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * Short-lived signed tickets (JWT, HS256) that let a member open ONE connection to the world server.
 * The world server checks the signature with the same secret, so it never has to trust the client:
 * who you are, which workspace you join and which rooms you may enter all come from the ticket.
 */
final class WorldTickets
{
    public const ISSUER = 'cirvo-api';

    public const AUDIENCE = 'cirvo-world';

    public const TTL_SECONDS = 60;

    /**
     * @param  list<string>  $roomIds  rooms of the workspace the member may enter
     * @param  bool  $mayRecord  may start a recording in rooms that allow it
     * @return array{ticket: string, expires_at: string, url: string}
     */
    public function issue(User $user, Workspace $workspace, ?OrganizationRole $role, array $roomIds, bool $mayRecord = false): array
    {
        return $this->sign($user->id, $user->name, $role?->value, $workspace, $roomIds, ['record' => $mayRecord]);
    }

    /**
     * A ticket for a guest: one room, no hallway, room messages only with `$chat`, and disconnected when the visit ends.
     *
     * @return array{ticket: string, expires_at: string, url: string}
     */
    public function issueForGuest(string $guestId, string $name, Workspace $workspace, string $roomId, Carbon $until, bool $chat): array
    {
        return $this->sign($guestId, $name, 'guest', $workspace, [$roomId], ['guest' => true, 'until' => $until->getTimestamp(), 'chat' => $chat]);
    }

    /**
     * @param  list<string>  $roomIds
     * @param  array<string, mixed>  $extra
     * @return array{ticket: string, expires_at: string, url: string}
     */
    private function sign(string $subject, string $name, ?string $role, Workspace $workspace, array $roomIds, array $extra = []): array
    {
        $secret = (string) config('services.world.ticket_secret');
        if ($secret === '') {
            throw new WorldUnavailable;
        }

        $now = Carbon::now();
        $expires = $now->copy()->addSeconds(self::TTL_SECONDS);

        $ticket = JWT::encode([
            'iss' => self::ISSUER,
            'aud' => self::AUDIENCE,
            'jti' => (string) Str::uuid(),
            'iat' => $now->getTimestamp(),
            'exp' => $expires->getTimestamp(),
            'sub' => $subject,
            'name' => $name,
            'role' => $role,
            'org' => $workspace->organization_id,
            'ws' => $workspace->id,
            'rooms' => array_values($roomIds),
            ...$extra,
        ], $secret, 'HS256');

        return ['ticket' => $ticket, 'expires_at' => $expires->toIso8601ZuluString(), 'url' => (string) config('services.world.url')];
    }
}
