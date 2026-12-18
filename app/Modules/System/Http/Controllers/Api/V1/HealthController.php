<?php

namespace App\Modules\System\Http\Controllers\Api\V1;

use App\Shared\Http\Controllers\ApiController;
use Illuminate\Http\JsonResponse;

/**
 * Public liveness check used by the SPA, mobile app and uptime monitors.
 *
 * @tags System
 */
final class HealthController extends ApiController
{
    /**
     * API health.
     *
     * Returns the app name, API version, the language chosen from `Accept-Language`, and server time (UTC).
     *
     * @unauthenticated
     */
    public function __invoke(): JsonResponse
    {
        return $this->ok([
            'status' => 'ok',
            'app' => config('app.name'),
            'version' => config('app.api_version'),
            'locale' => app()->getLocale(),
            'time' => now()->utc()->toIso8601String(),
        ]);
    }
}
