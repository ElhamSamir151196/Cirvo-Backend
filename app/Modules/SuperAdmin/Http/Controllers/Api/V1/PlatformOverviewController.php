<?php

namespace App\Modules\SuperAdmin\Http\Controllers\Api\V1;

use App\Modules\SuperAdmin\Services\PlatformOverview;
use App\Shared\Http\Controllers\ApiController;
use Illuminate\Http\JsonResponse;

/**
 * Platform operator: home screen numbers.
 *
 * @tags Super admin
 */
final class PlatformOverviewController extends ApiController
{
    /** Companies by status, accounts by status (and new ones in the last 7 days), unhandled contact messages. */
    public function __invoke(PlatformOverview $overview): JsonResponse
    {
        return $this->ok($overview->get());
    }
}
