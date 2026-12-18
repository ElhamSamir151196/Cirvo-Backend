<?php

namespace App\Modules\Member\Http\Controllers\Api\V1;

use App\Modules\Member\Actions\InviteMembersAction;
use App\Modules\Member\Actions\ManageInvitationAction;
use App\Modules\Member\Filters\InvitationFilters;
use App\Modules\Member\Http\Requests\InviteMembersRequest;
use App\Modules\Member\Http\Resources\InvitationResource;
use App\Modules\Member\Models\Invitation;
use App\Modules\Organization\Http\Concerns\InteractsWithOrganization;
use App\Shared\Http\Controllers\ApiController;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * @tags Invitations
 */
final class InvitationController extends ApiController
{
    use InteractsWithOrganization;

    /**
     * Invitations of the current organization (default: pending first, newest first). Requires `members.manage`.
     *
     * Filters: `filter[status]` (pending,accepted,revoked), `filter[role]`, `filter[search]` (phone).
     */
    public function index(Request $request): JsonResponse
    {
        $invitations = Invitation::query()
            ->with(['team', 'inviter'])
            ->filter(InvitationFilters::fromRequest($request))
            ->paginate(min(max($request->integer('per_page', 25), 1), 100));

        return $this->ok(InvitationResource::collection($invitations));
    }

    /**
     * Invite people by SMS (max 50 numbers). Numbers that are already members, or repeated, are returned in `skipped`
     * with a `reason` (already_member, duplicate). Requires `members.manage`.
     */
    public function store(InviteMembersRequest $request, InviteMembersAction $action): JsonResponse
    {
        $batch = $action->execute($this->organization($request), $this->actor($request), $request->toDto());

        $invited = collect($batch->invited)->each->load(['team', 'inviter']);

        return $this->created([
            'invited' => InvitationResource::collection($invited)->resolve($request),
            'skipped' => array_map(fn (array $row) => [
                ...$row,
                'message' => __('api.members.skip_reasons.'.$row['reason']),
            ], $batch->skipped),
        ], trans_choice('api.members.invitations_sent', count($batch->invited), ['count' => count($batch->invited)]));
    }

    /** Send the invitation again with a new link (at most once a minute). Requires `members.manage`. */
    public function resend(Request $request, Invitation $invitation, ManageInvitationAction $action): JsonResponse
    {
        $invitation = $action->resend($this->organization($request), $invitation, $this->actor($request));

        return $this->ok(new InvitationResource($invitation->load(['team', 'inviter'])), __('api.members.invitation_resent'));
    }

    /** Revoke a pending invitation; its link stops working. Requires `members.manage`. */
    public function destroy(Request $request, Invitation $invitation, ManageInvitationAction $action): JsonResponse
    {
        $invitation = $action->revoke($invitation, $this->actor($request));

        return $this->ok(new InvitationResource($invitation->load(['team', 'inviter'])), __('api.members.invitation_revoked'));
    }
}
