<?php

namespace App\Modules\AccessLink\Http\Controllers\Api\V1;

use App\Models\User;
use App\Modules\AccessLink\Actions\ResolvePrivateLinkAction;
use App\Modules\AccessLink\Support\LinkDestination;
use App\Shared\Http\Controllers\ApiController;
use App\Shared\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * @tags Guest entry
 */
final class PrivateLinkController extends ApiController
{
    /** Where a private link points. Signed-in members of the link's organization only (410 otherwise). */
    public function show(Request $request, string $code, ResolvePrivateLinkAction $action, TenantContext $tenant): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $link = $action->execute($code, $user);

        return $this->ok($tenant->runAs($link->organization_id, fn () => LinkDestination::of($link)));
    }
}
