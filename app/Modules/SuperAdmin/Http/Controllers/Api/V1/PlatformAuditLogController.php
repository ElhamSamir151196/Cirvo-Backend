<?php

namespace App\Modules\SuperAdmin\Http\Controllers\Api\V1;

use App\Modules\SuperAdmin\Filters\PlatformAuditLogFilters;
use App\Modules\SuperAdmin\Http\Resources\PlatformAuditLogResource;
use App\Modules\SuperAdmin\Models\PlatformAuditLog;
use App\Shared\Http\Controllers\ApiController;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Platform operator: what super admins did (newest first).
 *
 * @tags Super admin
 */
final class PlatformAuditLogController extends ApiController
{
    /**
     * Platform audit log.
     *
     * Filters: `filter[action]` (comma list), `filter[actor_id]`, `filter[organization_id]`,
     * `filter[target_user_id]`, `filter[date_from]`, `filter[date_to]`.
     */
    public function index(Request $request): JsonResponse
    {
        $entries = PlatformAuditLogFilters::fromRequest($request)
            ->apply(PlatformAuditLog::query()->with(['organization', 'targetUser']))
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(min(max($request->integer('per_page', 25), 1), 100));

        return $this->ok(PlatformAuditLogResource::collection($entries));
    }
}
