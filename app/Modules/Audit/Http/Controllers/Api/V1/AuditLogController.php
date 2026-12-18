<?php

namespace App\Modules\Audit\Http\Controllers\Api\V1;

use App\Modules\Audit\Filters\AuditLogFilters;
use App\Modules\Audit\Http\Resources\AuditLogResource;
use App\Modules\Audit\Models\AuditLog;
use App\Shared\Http\Controllers\ApiController;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * @tags Audit log
 */
final class AuditLogController extends ApiController
{
    /**
     * Organization audit log (newest first). Requires `audit.view`.
     *
     * Filters: `filter[action]` (comma list), `filter[actor_id]`, `filter[subject_id]`, `filter[date_from]`, `filter[date_to]`.
     */
    public function index(Request $request): JsonResponse
    {
        $entries = AuditLog::query()
            ->filter(AuditLogFilters::fromRequest($request))
            ->orderByDesc('created_at')
            ->orderByDesc('id') // UUIDv7 is time-ordered: stable order inside the same second
            ->paginate(min(max($request->integer('per_page', 25), 1), 100));

        return $this->ok(AuditLogResource::collection($entries));
    }
}
