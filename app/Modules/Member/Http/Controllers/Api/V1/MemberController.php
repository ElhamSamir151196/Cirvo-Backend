<?php

namespace App\Modules\Member\Http\Controllers\Api\V1;

use App\Modules\Member\Actions\ChangeMemberAccessAction;
use App\Modules\Member\Actions\CreateMemberAction;
use App\Modules\Member\Actions\UpdateMemberAction;
use App\Modules\Member\Enums\InvitationStatus;
use App\Modules\Member\Filters\MemberFilters;
use App\Modules\Member\Http\Requests\CreateMemberRequest;
use App\Modules\Member\Http\Requests\MemberActionRequest;
use App\Modules\Member\Http\Requests\UpdateMemberRequest;
use App\Modules\Member\Http\Resources\MemberResource;
use App\Modules\Member\Models\Invitation;
use App\Modules\Member\Models\Team;
use App\Modules\Member\Support\MemberQuery;
use App\Modules\Organization\Http\Concerns\InteractsWithOrganization;
use App\Modules\Organization\Models\OrganizationMember;
use App\Shared\Http\Controllers\ApiController;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * @tags Members
 */
final class MemberController extends ApiController
{
    use InteractsWithOrganization;

    public function __construct(private readonly MemberQuery $members) {}

    /**
     * Members of the current organization. Requires `members.view`.
     *
     * Filters: `filter[role]` (admin,mentor,student), `filter[team]` (team slug or `none`), `filter[status]`
     * (active,suspended), `filter[search]` (name or phone). Sort: `name`, `joined_at`, `last_login_at` (prefix `-` for desc).
     * `meta.counts` holds the header/tab counters.
     */
    public function index(Request $request): JsonResponse
    {
        $organizationId = $this->organization($request)->id;

        $page = $this->members->forOrganization($organizationId)
            ->filter(MemberFilters::fromRequest($request))
            ->paginate(min(max($request->integer('per_page', 25), 1), 100));

        $this->members->withRoles($page->getCollection());

        $counts = $this->members->counts(
            $organizationId,
            Invitation::query()->where('status', InvitationStatus::Pending)->where('expires_at', '>', now())->count(),
            Team::query()->count(),
        );

        return $this->ok(MemberResource::collection($page), meta: ['counts' => $counts]);
    }

    /** One member. Requires `members.view`. */
    public function show(OrganizationMember $member): JsonResponse
    {
        $this->members->withRoles(collect([$member]));

        return $this->ok(new MemberResource($member));
    }

    /**
     * Add a mentor or student without an invitation: `name`, `phone`, `password`, `role`, `team_id?`. They sign in
     * with that password and must choose their own first. A phone that already has an account fails on `phone`:
     * send an invitation instead. Requires `members.manage`.
     */
    public function store(CreateMemberRequest $request, CreateMemberAction $action): JsonResponse
    {
        $member = $action->execute($this->organization($request), $this->actor($request), $request->toDto());
        $this->members->withRoles(collect([$member]));

        return $this->created(new MemberResource($member), __('api.members.created'));
    }

    /** Change role and/or team. Not allowed on yourself or the organization owner. Requires `members.manage`. */
    public function update(UpdateMemberRequest $request, OrganizationMember $member, UpdateMemberAction $action): JsonResponse
    {
        $this->authorize('manage', $member);

        $member = $action->execute($member, $request->toDto(), $this->actor($request));
        $this->members->withRoles(collect([$member]));

        return $this->ok(new MemberResource($member), __('api.members.updated'));
    }

    /** Remove the member from this organization (their account stays). Requires `members.manage`. */
    public function destroy(MemberActionRequest $request, OrganizationMember $member, ChangeMemberAccessAction $action): JsonResponse
    {
        $this->authorize('manage', $member);

        $action->remove($member, $this->actor($request), $request->reason());

        return $this->ok(null, __('api.members.removed'));
    }

    /** Suspend: the member can't enter this organization until reactivated. Requires `members.manage`. */
    public function suspend(MemberActionRequest $request, OrganizationMember $member, ChangeMemberAccessAction $action): JsonResponse
    {
        $this->authorize('manage', $member);

        $member = $action->suspend($member, $this->actor($request), $request->reason());
        $this->members->withRoles(collect([$member]));

        return $this->ok(new MemberResource($member), __('api.members.suspended'));
    }

    /** Reactivate a suspended member. Requires `members.manage`. */
    public function reactivate(Request $request, OrganizationMember $member, ChangeMemberAccessAction $action): JsonResponse
    {
        $this->authorize('manage', $member);

        $member = $action->reactivate($member, $this->actor($request));
        $this->members->withRoles(collect([$member]));

        return $this->ok(new MemberResource($member), __('api.members.reactivated'));
    }

    /** "Revoke sessions": sign the member out on all devices. Requires `members.manage`. */
    public function revokeSessions(MemberActionRequest $request, OrganizationMember $member, ChangeMemberAccessAction $action): JsonResponse
    {
        $this->authorize('manage', $member);

        $count = $action->revokeSessions($member, $this->actor($request), $request->reason());

        return $this->ok(['revoked' => $count], __('api.members.sessions_revoked'));
    }
}
