<?php

namespace App\Modules\Member\Http\Controllers\Api\V1;

use App\Modules\Auth\Http\Resources\AccessTokenResource;
use App\Modules\Member\Actions\AcceptInvitationAction;
use App\Modules\Member\Http\Requests\AcceptInvitationRequest;
use App\Modules\Member\Http\Resources\InvitationPreviewResource;
use App\Shared\Http\Controllers\ApiController;
use Illuminate\Http\JsonResponse;

/**
 * Public endpoints behind the SMS link `{FRONTEND_URL}/invite/{token}`. No sign-in required.
 *
 * @tags Invitations
 */
final class InvitationLinkController extends ApiController
{
    /**
     * Preview an invitation: organization, role, masked phone and whether the phone already has an account.
     * Unknown, expired, revoked or used links → 410 `invitation_invalid`.
     *
     * @unauthenticated
     */
    public function show(string $token): JsonResponse
    {
        return $this->ok(new InvitationPreviewResource(AcceptInvitationAction::findUsable($token)));
    }

    /**
     * Accept an invitation and sign in. New phone: send `name`, `password`, `password_confirmation`.
     * Existing account: send that account's `password`. Returns the same payload as login.
     *
     * @unauthenticated
     */
    public function accept(AcceptInvitationRequest $request, string $token, AcceptInvitationAction $action): JsonResponse
    {
        $organization = AcceptInvitationAction::findUsable($token)->organization->name;
        $issued = $action->execute($request->toDto($token));

        return $this->ok(new AccessTokenResource($issued), __('api.members.invitation_accepted', ['name' => $organization]));
    }
}
