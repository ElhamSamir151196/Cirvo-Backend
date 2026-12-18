<?php

namespace App\Modules\AccessLink\Http\Controllers\Api\V1;

use App\Modules\AccessLink\Actions\CreateAccessLinkAction;
use App\Modules\AccessLink\Actions\DecideGuestAction;
use App\Modules\AccessLink\Actions\RevokeAccessLinkAction;
use App\Modules\AccessLink\Enums\AccessLinkType;
use App\Modules\AccessLink\Enums\GuestStatus;
use App\Modules\AccessLink\Http\Requests\CreateAccessLinkRequest;
use App\Modules\AccessLink\Http\Resources\AccessLinkResource;
use App\Modules\AccessLink\Http\Resources\GuestSessionResource;
use App\Modules\AccessLink\Models\AccessLink;
use App\Modules\AccessLink\Models\GuestSession;
use App\Modules\Organization\Http\Concerns\InteractsWithOrganization;
use App\Shared\Http\Controllers\ApiController;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Managing access links of the current organization. Requires `access_links.manage`.
 *
 * @tags Access links
 */
final class AccessLinkController extends ApiController
{
    use InteractsWithOrganization;

    /**
     * Links, newest first, with the stat cards in `meta.stats` (active links, guests this month,
     * revoked links). Filters: `type` (private|guest|passwordless), `status` (active|inactive).
     */
    public function index(Request $request): JsonResponse
    {
        $request->validate([
            'type' => ['sometimes', Rule::enum(AccessLinkType::class)],
            'status' => ['sometimes', 'in:active,inactive'],
        ]);

        $links = AccessLink::query()
            ->with(['workspace', 'room', 'targetUser', 'creator'])
            ->withCount('pendingGuests')
            ->when($request->filled('type'), fn (Builder $query) => $query->where('type', $request->string('type')->toString()))
            ->when($request->input('status') === 'active', fn (Builder $query) => $query->active())
            ->when($request->input('status') === 'inactive', fn (Builder $query) => $query->whereNotIn('id', AccessLink::query()->active()->select('id')))
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(min(max($request->integer('per_page', 25), 1), 100));

        $stats = [
            'active' => AccessLink::query()->active()->count(),
            'guests_this_month' => GuestSession::query()
                ->where('created_at', '>=', now()->startOfMonth())
                ->where('status', '!=', GuestStatus::Denied)
                ->count(),
            'revoked' => AccessLink::query()->whereNotNull('revoked_at')->count(),
        ];

        return $this->ok(AccessLinkResource::collection($links), meta: ['stats' => $stats]);
    }

    /**
     * Create a link. The response's `url` is the full link; for guest and passwordless links
     * this is the only time it is returned (only its hash is stored).
     */
    public function store(CreateAccessLinkRequest $request, CreateAccessLinkAction $action): JsonResponse
    {
        $issued = $action->execute($request->toDto(), $this->organization($request), $this->actor($request));
        $link = $issued->link->load(['workspace', 'room', 'targetUser', 'creator'])->loadCount('pendingGuests');

        return $this->created([
            'link' => (new AccessLinkResource($link))->resolve($request),
            'url' => $issued->url,
        ], __('api.links.created'));
    }

    /** Revoke a link; it stops working at once. Optional `reason` goes to the audit log. */
    public function destroy(Request $request, AccessLink $accessLink, RevokeAccessLinkAction $action): JsonResponse
    {
        $request->validate(['reason' => ['nullable', 'string', 'max:500']]);
        $link = $action->execute($accessLink, $this->actor($request), $request->input('reason'));

        return $this->ok(new AccessLinkResource($link->load(['workspace', 'room', 'targetUser', 'creator'])), __('api.links.revoked'));
    }

    /** Guests who used a guest link, waiting ones first. */
    public function guests(AccessLink $accessLink): JsonResponse
    {
        $guests = $accessLink->guests()
            ->orderByRaw('case when status = ? then 0 else 1 end', [GuestStatus::Pending->value])
            ->orderByDesc('created_at')
            ->limit(200)
            ->get();

        return $this->ok(GuestSessionResource::collection($guests));
    }

    /** Let a waiting guest in. */
    public function approveGuest(Request $request, AccessLink $accessLink, GuestSession $guest, DecideGuestAction $action): JsonResponse
    {
        return $this->ok(new GuestSessionResource($action->approve($guest, $this->actor($request))), __('api.links.guest_approved'));
    }

    /** Turn a waiting guest away. */
    public function denyGuest(Request $request, AccessLink $accessLink, GuestSession $guest, DecideGuestAction $action): JsonResponse
    {
        return $this->ok(new GuestSessionResource($action->deny($guest, $this->actor($request))), __('api.links.guest_denied'));
    }
}
