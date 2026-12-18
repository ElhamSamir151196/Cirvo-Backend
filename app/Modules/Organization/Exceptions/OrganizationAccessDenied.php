<?php

namespace App\Modules\Organization\Exceptions;

use App\Shared\Exceptions\BusinessException;
use Symfony\Component\HttpFoundation\Response;

/** The user is not an active member of the requested (active) organization. */
final class OrganizationAccessDenied extends BusinessException
{
    protected string $errorCode = 'organization_access_denied';

    protected int $status = Response::HTTP_FORBIDDEN;

    public function __construct()
    {
        parent::__construct(__('api.organizations.access_denied'));
    }
}
