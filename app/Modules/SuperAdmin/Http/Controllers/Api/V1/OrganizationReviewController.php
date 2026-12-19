<?php

namespace App\Modules\SuperAdmin\Http\Controllers\Api\V1;

use App\Models\User;
use App\Modules\Organization\Filters\OrganizationFilters;
use App\Modules\Organization\Models\Organization;
use App\Modules\Organization\Repositories\Contracts\OrganizationRepositoryInterface;
use App\Modules\SuperAdmin\Actions\ReviewOrganizationAction;
use App\Modules\SuperAdmin\Http\Requests\RejectOrganizationRequest;
use App\Modules\SuperAdmin\Http\Resources\PlatformOrganizationResource;
use App\Modules\SuperAdmin\Services\PlatformOrganizationStats;
use App\Shared\Http\Controllers\ApiController;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Platform operator: every company, and the review queue of self-registered ones.
 *
 * @tags Super admin
 */
final class OrganizationReviewController extends ApiController
{
    public function __construct(private readonly OrganizationRepositoryInterface $organizations) {}

    /**
     * List organizations (every status), each with its owner and `members_count`.
     *
     * Filters: `filter[status]=pending` (or a comma list), `filter[search]=`, `filter[date_from]`, `filter[date_to]`.
     * Sort: `sort=-created_at` (default) or `sort=name`.
     */
    public function index(Request $request): JsonResponse
    {
        $page = $this->organizations->paginateForPlatform(OrganizationFilters::fromRequest($request), $request->integer('per_page', 15));

        return $this->ok(PlatformOrganizationResource::collection($page));
    }

    /** One company with its counters: members by status, workspaces, rooms, last activity. */
    public function show(Organization $organization, PlatformOrganizationStats $stats): JsonResponse
    {
        return $this->ok((new PlatformOrganizationResource($organization->load('owner')))->withStats($stats->for($organization)));
    }

    /** Approve a pending company (its admin can sign in right after). */
    public function approve(Request $request, Organization $organization, ReviewOrganizationAction $action): JsonResponse
    {
        /** @var User $reviewer */
        $reviewer = $request->user();

        return $this->ok(
            new PlatformOrganizationResource($action->approve($organization, $reviewer)),
            __('api.organizations.approved'),
        );
    }

    /** Reject a pending company with a reason. */
    public function reject(RejectOrganizationRequest $request, Organization $organization, ReviewOrganizationAction $action): JsonResponse
    {
        /** @var User $reviewer */
        $reviewer = $request->user();

        return $this->ok(
            new PlatformOrganizationResource($action->reject($organization, $reviewer, $request->string('reason')->toString())),
            __('api.organizations.rejected'),
        );
    }
}
