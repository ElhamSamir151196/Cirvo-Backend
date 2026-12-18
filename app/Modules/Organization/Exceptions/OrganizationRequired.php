<?php

namespace App\Modules\Organization\Exceptions;

use App\Shared\Exceptions\BusinessException;
use Symfony\Component\HttpFoundation\Response;

/** The user belongs to several organizations and the request did not say which one (X-Organization header). */
final class OrganizationRequired extends BusinessException
{
    protected string $errorCode = 'organization_required';

    protected int $status = Response::HTTP_BAD_REQUEST;

    public function __construct()
    {
        parent::__construct(__('api.errors.no_organization'));
    }
}
