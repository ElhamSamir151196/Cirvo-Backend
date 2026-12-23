<?php

namespace App\Modules\Organization\Http\Middleware;

use App\Models\User;
use App\Modules\Auth\Exceptions\PasswordChangeRequired;
use App\Modules\Organization\Enums\MemberStatus;
use App\Modules\Organization\Enums\OrganizationStatus;
use App\Modules\Organization\Exceptions\OrganizationAccessDenied;
use App\Modules\Organization\Exceptions\OrganizationRequired;
use App\Modules\Organization\Models\OrganizationMember;
use App\Shared\Tenancy\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Selects the organization (tenant) for an authenticated request. Route alias: "organization".
 *
 * - Header `X-Organization: {organization id or slug}` picks one of the user's organizations.
 * - Without the header, a user with exactly one active organization gets it automatically.
 * - An account that still has the password an admin gave it gets 403 `password_change_required`.
 * - The user must be an ACTIVE member of an ACTIVE organization, otherwise 403.
 *
 * On success it sets TenantContext (tenant data scope) and Spatie's team id (roles/permissions),
 * and shares the membership as $request->attributes->get('membership').
 * Must run after auth:sanctum.
 */
final class ResolveOrganization
{
    public const HEADER = 'X-Organization';

    public function __construct(private readonly TenantContext $tenant) {}

    public function handle(Request $request, Closure $next): Response
    {
        /** @var User $user */
        $user = $request->user();
        if ($user->must_change_password) {
            throw new PasswordChangeRequired;
        }
        $requested = $request->header(self::HEADER);

        $query = OrganizationMember::query()
            ->with('organization')
            ->where('user_id', $user->id)
            ->where('status', MemberStatus::Active)
            ->whereRelation('organization', 'status', OrganizationStatus::Active->value);

        if (is_string($requested) && $requested !== '') {
            $membership = $query->whereHas('organization', fn ($q) => Str::isUuid($requested)
                ? $q->whereKey($requested)
                : $q->where('slug', $requested)
            )->first();
        } else {
            $memberships = $query->limit(2)->get();

            if ($memberships->count() > 1) {
                throw new OrganizationRequired;
            }

            $membership = $memberships->first();
        }

        if ($membership === null) {
            throw new OrganizationAccessDenied;
        }

        $this->tenant->set($membership->organization_id);
        setPermissionsTeamId($membership->organization_id);
        $user->unsetRelation('roles')->unsetRelation('permissions');
        $request->attributes->set('membership', $membership);

        return $next($request);
    }
}
