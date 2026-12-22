<?php

namespace App\Modules\AccessLink\Http\Controllers\Api\V1;

use App\Modules\AccessLink\Models\GuestSession;
use App\Modules\AccessLink\Services\GuestAccess;
use App\Modules\Media\Actions\IssueMediaTokenAction;
use App\Modules\Media\Http\Requests\MediaTokenRequest;
use App\Modules\Media\Services\MediaPasses;
use App\Modules\Workspace\Models\Room;
use App\Modules\World\Exceptions\WorldUnavailable;
use App\Modules\World\Services\WorldMaps;
use App\Modules\World\Services\WorldTickets;
use App\Shared\Http\Controllers\ApiController;
use App\Shared\Tenancy\TenantContext;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The office for an approved guest: their one room, nothing else. Header: `X-Guest-Token`.
 * `guest_not_admitted` (403): still waiting or turned away. `link_unavailable` (410): the visit is over.
 *
 * @tags Guest entry
 */
final class GuestOfficeController extends ApiController
{
    public function __construct(
        private readonly TenantContext $tenant,
        private readonly GuestAccess $access,
    ) {}

    /** The map a guest may see: like the members' office, with everything outside their room left out. */
    public function show(Request $request, WorldMaps $maps): JsonResponse
    {
        return $this->inRoom($request, function (GuestSession $guest, Room $room) use ($maps): array {
            $workspace = $guest->accessLink->workspace;
            $map = $maps->for($workspace)->onlyRoom($room->id) ?? throw new WorldUnavailable;
            $map = $map->toArray();
            $map['rooms'] = array_map(fn (array $item) => [...$item, 'can_enter' => true], $map['rooms']);

            return ['workspace' => ['id' => $workspace->id, 'slug' => $workspace->slug, 'name' => $workspace->name], ...$map];
        });
    }

    /** A one-time ticket (60 seconds) for the world server, limited to the guest's room. */
    public function ticket(Request $request, WorldTickets $tickets): JsonResponse
    {
        return $this->inRoom($request, fn (GuestSession $guest, Room $room): array => $tickets->issueForGuest(
            $guest->id, $guest->display_name, $guest->accessLink->workspace, $room->id, $guest->expires_at,
            GuestAccess::permissions($guest->accessLink)['chat'],
        ));
    }

    /** Exchanges a media pass for a join token. `allowed`: what both the link and the room let guests use. */
    public function mediaToken(MediaTokenRequest $request, MediaPasses $passes, IssueMediaTokenAction $issue): JsonResponse
    {
        return $this->inRoom($request, fn (GuestSession $guest, Room $room): array => $issue->forGuest(
            $guest->id, $guest->display_name, $room, $guest->organization_id,
            GuestAccess::permissions($guest->accessLink), $guest->expires_at, $passes->verify($request->validated('pass')),
        ));
    }

    /** @param Closure(GuestSession, Room): array<string, mixed> $respond */
    private function inRoom(Request $request, Closure $respond): JsonResponse
    {
        $guest = $this->access->session($request);

        return $this->ok($this->tenant->runAs($guest->organization_id, fn () => $respond($guest, $this->access->room($guest))));
    }
}
