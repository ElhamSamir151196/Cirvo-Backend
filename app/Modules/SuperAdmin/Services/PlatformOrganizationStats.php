<?php

namespace App\Modules\SuperAdmin\Services;

use App\Models\User;
use App\Modules\Organization\Models\Organization;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Counters for one company on the platform detail page. Counts and dates only: no customer content.
 * Plain queries on purpose: tenant models are scoped to the current organization, and the platform has none.
 */
final class PlatformOrganizationStats
{
    /**
     * @return array{members: array<string, int>, workspaces: int, rooms: int, last_activity_at: ?string}
     */
    public function for(Organization $organization): array
    {
        $members = DB::table('organization_members')
            ->where('organization_id', $organization->id)
            ->selectRaw('status, count(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status')
            ->map(fn ($total) => (int) $total)
            ->all();

        $lastActivity = DB::table('personal_access_tokens')
            ->where('tokenable_type', (new User)->getMorphClass())
            ->whereIn('tokenable_id', DB::table('organization_members')->select('user_id')->where('organization_id', $organization->id))
            ->max('last_used_at');

        return [
            'members' => ['total' => array_sum($members)] + $members,
            'workspaces' => DB::table('workspaces')->where('organization_id', $organization->id)->count(),
            'rooms' => DB::table('rooms')->where('organization_id', $organization->id)->count(),
            'last_activity_at' => $lastActivity === null ? null : Carbon::parse($lastActivity)->toIso8601String(),
        ];
    }
}
