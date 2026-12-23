<?php

namespace App\Modules\AccessLink\Http\Controllers\Api\V1;

use App\Modules\AccessLink\Actions\JoinAsGuestAction;
use App\Modules\AccessLink\Enums\GuestStatus;
use App\Modules\AccessLink\Http\Requests\JoinAsGuestRequest;
use App\Modules\AccessLink\Http\Resources\GuestSessionResource;
use App\Modules\AccessLink\Models\AccessLink;
use App\Modules\AccessLink\Models\GuestSession;
use App\Modules\AccessLink\Services\GuestAccess;
use App\Modules\AccessLink\Support\LinkDestination;
use App\Shared\Http\Controllers\ApiController;
use App\Shared\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Public guest entry: no account, no sign-in. A guest is never a member (SRS §4.4).
 *
 * @tags Guest entry
 */
final class GuestLinkController extends ApiController
{
    public function __construct(private readonly TenantContext $tenant) {}

    /** What the guest link opens: company, destination, features, approval, spots left. */
    public function show(string $token): JsonResponse
    {
        $link = JoinAsGuestAction::findUsable($token);

        return $this->ok($this->tenant->runAs($link->organization_id, fn () => [
            ...LinkDestination::of($link),
            'requires_approval' => $link->requires_approval,
            'permissions' => GuestAccess::permissions($link),
            'expires_at' => $link->expires_at?->toIso8601String(),
            'spots_left' => $link->max_uses === null ? null : max(0, $link->max_uses - $link->uses_count),
        ]));
    }

    /**
     * Join with a display name. Returns the guest session and its `token` (send it back as the
     * `X-Guest-Token` header). Status is `approved`, or `pending` while a host decides.
     */
    public function join(JoinAsGuestRequest $request, string $token, JoinAsGuestAction $action): JsonResponse
    {
        $issued = $action->execute($token, $request->displayName(), $request->ip());

        return $this->created($this->tenant->runAs($issued->guest->organization_id, fn () => [
            'guest' => (new GuestSessionResource($issued->guest))->resolve($request),
            'token' => $issued->token,
            ...LinkDestination::of($issued->guest->accessLink),
            'permissions' => GuestAccess::permissions($issued->guest->accessLink),
        ]), $issued->guest->status === GuestStatus::Pending ? __('api.links.guest_waiting') : __('api.links.guest_joined'));
    }

    /** The current guest session (polled while waiting for approval). Header: `X-Guest-Token`. */
    public function current(Request $request, GuestAccess $access): JsonResponse
    {
        $guest = $access->session($request);
        if ($guest->status === GuestStatus::Pending) {
            // Hosts are only asked about guests who are still waiting.
            GuestSession::query()->withoutGlobalScopes()->whereKey($guest->id)->update(['last_seen_at' => now()]);
        }

        return $this->ok($this->tenant->runAs($guest->organization_id, function () use ($request, $guest): array {
            /** @var AccessLink $link */
            $link = $guest->accessLink;

            return [
                'guest' => (new GuestSessionResource($guest))->resolve($request),
                ...LinkDestination::of($link),
                'permissions' => GuestAccess::permissions($link),
            ];
        }));
    }
}
