<?php

namespace App\Modules\SuperAdmin\Services;

use App\Models\User;
use App\Modules\Audit\Filters\AuditLogFilters;
use App\Modules\Audit\Models\AuditLog;
use App\Modules\Organization\Models\Organization;
use App\Shared\Tenancy\OrganizationScope;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Reads organization audit logs across tenants for the platform operator (newest first).
 * The tenant scope is lifted explicitly here, and only here.
 */
final class PlatformHistoryQuery
{
    /**
     * @return LengthAwarePaginator<int, AuditLog>
     */
    public function forOrganization(Organization $organization, AuditLogFilters $filters, int $perPage): LengthAwarePaginator
    {
        return $this->paginate($this->base()->where('organization_id', $organization->id), $filters, $perPage);
    }

    /**
     * What a person did, and what was done to their account or memberships, in every company.
     *
     * @return LengthAwarePaginator<int, AuditLog>
     */
    public function forUser(User $user, AuditLogFilters $filters, int $perPage): LengthAwarePaginator
    {
        $membershipIds = DB::table('organization_members')->select('id')->where('user_id', $user->id);

        $query = $this->base()
            ->with('organization')
            ->where(fn (Builder $q) => $q
                ->where('actor_id', $user->id)
                ->orWhere('subject_id', $user->id)
                ->orWhereIn('subject_id', $membershipIds));

        return $this->paginate($query, $filters, $perPage);
    }

    /** @return Builder<AuditLog> */
    private function base(): Builder
    {
        return AuditLog::query()->withoutGlobalScope(OrganizationScope::class);
    }

    /**
     * @param  Builder<AuditLog>  $query
     * @return LengthAwarePaginator<int, AuditLog>
     */
    private function paginate(Builder $query, AuditLogFilters $filters, int $perPage): LengthAwarePaginator
    {
        return $filters->apply($query)
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(min(max($perPage, 1), 100));
    }
}
