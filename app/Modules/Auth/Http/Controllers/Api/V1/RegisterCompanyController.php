<?php

namespace App\Modules\Auth\Http\Controllers\Api\V1;

use App\Modules\Auth\Actions\RegisterCompanyAction;
use App\Modules\Auth\Http\Requests\RegisterCompanyRequest;
use App\Modules\Organization\Http\Resources\OrganizationSummaryResource;
use App\Shared\Http\Controllers\ApiController;
use Illuminate\Http\JsonResponse;

/**
 * @tags Auth
 */
final class RegisterCompanyController extends ApiController
{
    /**
     * Register a company.
     *
     * Creates the company in `pending` status with the caller as its admin. No token is returned:
     * the admin can sign in after a platform admin approves the company.
     *
     * @unauthenticated
     */
    public function __invoke(RegisterCompanyRequest $request, RegisterCompanyAction $action): JsonResponse
    {
        $organization = $action->execute($request->toDto());

        return $this->created(new OrganizationSummaryResource($organization), __('api.auth.registration_received'));
    }
}
