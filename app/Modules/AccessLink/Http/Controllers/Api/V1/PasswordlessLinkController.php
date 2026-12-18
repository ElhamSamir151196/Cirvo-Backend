<?php

namespace App\Modules\AccessLink\Http\Controllers\Api\V1;

use App\Modules\AccessLink\Actions\ConsumePasswordlessLinkAction;
use App\Modules\AccessLink\Http\Requests\ConsumePasswordlessLinkRequest;
use App\Modules\AccessLink\Support\LinkDestination;
use App\Modules\Auth\Http\Resources\AccessTokenResource;
use App\Shared\Http\Controllers\ApiController;
use App\Shared\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;

/**
 * @tags Guest entry
 */
final class PasswordlessLinkController extends ApiController
{
    /**
     * Sign in with a passwordless link (single use, short-lived, for one member). Returns the same
     * token payload as login, plus `meta.destination` (organization / workspace / room slugs).
     */
    public function consume(ConsumePasswordlessLinkRequest $request, string $token, ConsumePasswordlessLinkAction $action, TenantContext $tenant): JsonResponse
    {
        [$issued, $link] = $action->execute($token, $request->deviceName(), $request->ip(), $request->userAgent());

        return $this->ok(
            new AccessTokenResource($issued),
            __('api.links.signed_in'),
            ['destination' => $tenant->runAs($link->organization_id, fn () => LinkDestination::of($link))],
        );
    }
}
