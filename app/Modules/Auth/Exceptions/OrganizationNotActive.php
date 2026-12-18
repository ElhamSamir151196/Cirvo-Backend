<?php

namespace App\Modules\Auth\Exceptions;

use App\Modules\Organization\Enums\OrganizationStatus;
use App\Shared\Exceptions\BusinessException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Correct password, but the user's company can't be used yet / anymore.
 * Codes: organization_pending | organization_rejected | organization_suspended
 * (the sign-in screen shows a different alert for each).
 */
final class OrganizationNotActive extends BusinessException
{
    protected int $status = Response::HTTP_FORBIDDEN;

    public function __construct(OrganizationStatus $status, string $organizationName)
    {
        $this->errorCode = 'organization_'.$status->value;

        parent::__construct(__('api.auth.organization_'.$status->value, ['name' => $organizationName]));
    }
}
