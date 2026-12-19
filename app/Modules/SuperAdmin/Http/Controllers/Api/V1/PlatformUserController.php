<?php

namespace App\Modules\SuperAdmin\Http\Controllers\Api\V1;

use App\Models\User;
use App\Modules\Audit\Filters\AuditLogFilters;
use App\Modules\Member\Support\MemberRoles;
use App\Modules\Organization\Models\OrganizationMember;
use App\Modules\SuperAdmin\Actions\ChangeUserAccessAction;
use App\Modules\SuperAdmin\Enums\PlatformAuditAction;
use App\Modules\SuperAdmin\Filters\PlatformUserFilters;
use App\Modules\SuperAdmin\Http\Requests\SuspendRequest;
use App\Modules\SuperAdmin\Http\Resources\PlatformHistoryEntryResource;
use App\Modules\SuperAdmin\Http\Resources\PlatformUserResource;
use App\Modules\SuperAdmin\Services\PlatformAuditLogger;
use App\Modules\SuperAdmin\Services\PlatformHistoryQuery;
use App\Shared\Http\Controllers\ApiController;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Platform operator: every account on the platform, across companies.
 * No impersonation and no editing of profile or password, on purpose.
 *
 * @tags Super admin
 */
final class PlatformUserController extends ApiController
{
    /**
     * List accounts with their number of companies.
     *
     * Filters: `filter[search]` (name, phone), `filter[status]=active|suspended`,
     * `filter[organization]={id or slug}`, `filter[super_admin]=1`, `filter[date_from]`, `filter[date_to]`.
     * Sort: `sort=-created_at` (default), `name`, `-last_login_at`.
     */
    public function index(Request $request): JsonResponse
    {
        $users = PlatformUserFilters::fromRequest($request)
            ->apply(User::query()->withCount('memberships'))
            ->paginate(min(max($request->integer('per_page', 15), 1), 100));

        return $this->ok(PlatformUserResource::collection($users));
    }

    /** One account: its companies (with role and membership status) and its signed-in devices. */
    public function show(User $user, MemberRoles $roles): JsonResponse
    {
        $user->load([
            'memberships' => fn ($q) => $q->with(['organization' => fn ($o) => $o->withTrashed()])->orderByDesc('joined_at'),
            'tokens' => fn ($q) => $q->orderByDesc('last_used_at'),
        ]);

        $user->memberships->each(fn (OrganizationMember $m) => $m->setAttribute(
            'role_name',
            $roles->forUsers($m->organization_id, [$user->id])[$user->id] ?? null,
        ));

        return $this->ok(new PlatformUserResource($user));
    }

    /** Suspend an account with a reason: it is signed out everywhere and can't sign in. */
    public function suspend(SuspendRequest $request, User $user, ChangeUserAccessAction $action): JsonResponse
    {
        return $this->ok(
            new PlatformUserResource($action->suspend($user, $this->actor($request), $request->string('reason')->toString())),
            __('api.platform.user_suspended'),
        );
    }

    /** Reactivate a suspended account. */
    public function reactivate(Request $request, User $user, ChangeUserAccessAction $action): JsonResponse
    {
        return $this->ok(
            new PlatformUserResource($action->reactivate($user, $this->actor($request))),
            __('api.platform.user_reactivated'),
        );
    }

    /** Sign the account out of every device. */
    public function revokeSessions(Request $request, User $user, ChangeUserAccessAction $action): JsonResponse
    {
        $count = $action->revokeSessions($user, $this->actor($request));

        return $this->ok(['revoked' => $count], __('api.platform.user_sessions_revoked', ['count' => $count]));
    }

    /**
     * What this person did, and what was done to their account, in every company (newest first).
     * Metadata only. Opening it (page 1) is recorded in the platform audit log.
     *
     * Filters: `filter[action]` (comma list), `filter[date_from]`, `filter[date_to]`.
     */
    public function history(Request $request, User $user, PlatformHistoryQuery $history, PlatformAuditLogger $platformAudit): JsonResponse
    {
        if ($request->integer('page', 1) <= 1) {
            $platformAudit->record(PlatformAuditAction::UserHistoryViewed, $this->actor($request), target: $user);
        }

        $entries = $history->forUser($user, AuditLogFilters::fromRequest($request), $request->integer('per_page', 25));

        return $this->ok(PlatformHistoryEntryResource::collection($entries));
    }

    private function actor(Request $request): User
    {
        /** @var User */
        return $request->user();
    }
}
