<?php

namespace App\Modules\SuperAdmin\Http\Controllers\Api\V1;

use App\Models\User;
use App\Modules\Audit\Filters\AuditLogFilters;
use App\Modules\Organization\Models\Organization;
use App\Modules\SuperAdmin\Actions\ChangeOrganizationStatusAction;
use App\Modules\SuperAdmin\Enums\PlatformAuditAction;
use App\Modules\SuperAdmin\Http\Requests\SuspendRequest;
use App\Modules\SuperAdmin\Http\Resources\PlatformHistoryEntryResource;
use App\Modules\SuperAdmin\Http\Resources\PlatformOrganizationResource;
use App\Modules\SuperAdmin\Services\PlatformAuditLogger;
use App\Modules\SuperAdmin\Services\PlatformHistoryQuery;
use App\Shared\Http\Controllers\ApiController;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Platform operator: suspend / reactivate a company and read its activity history.
 *
 * @tags Super admin
 */
final class PlatformOrganizationController extends ApiController
{
    /** Suspend an active company with a reason. Its members can't sign in until it is reactivated. */
    public function suspend(SuspendRequest $request, Organization $organization, ChangeOrganizationStatusAction $action): JsonResponse
    {
        return $this->ok(
            new PlatformOrganizationResource($action->suspend($organization, $this->actor($request), $request->string('reason')->toString())),
            __('api.platform.organization_suspended'),
        );
    }

    /** Reactivate a suspended company. */
    public function reactivate(Request $request, Organization $organization, ChangeOrganizationStatusAction $action): JsonResponse
    {
        return $this->ok(
            new PlatformOrganizationResource($action->reactivate($organization, $this->actor($request))),
            __('api.platform.organization_reactivated'),
        );
    }

    /**
     * Company activity history (its audit log, newest first). Metadata only, no before/after values.
     *
     * Opening it (page 1) is itself recorded in the platform audit log.
     * Filters: `filter[action]` (comma list), `filter[actor_id]`, `filter[date_from]`, `filter[date_to]`.
     */
    public function history(Request $request, Organization $organization, PlatformHistoryQuery $history, PlatformAuditLogger $platformAudit): JsonResponse
    {
        if ($request->integer('page', 1) <= 1) {
            $platformAudit->record(PlatformAuditAction::OrganizationHistoryViewed, $this->actor($request), organization: $organization);
        }

        $entries = $history->forOrganization($organization, AuditLogFilters::fromRequest($request), $request->integer('per_page', 25));

        return $this->ok(PlatformHistoryEntryResource::collection($entries));
    }

    private function actor(Request $request): User
    {
        /** @var User */
        return $request->user();
    }
}
