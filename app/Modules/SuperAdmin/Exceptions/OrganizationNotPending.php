<?php

namespace App\Modules\SuperAdmin\Exceptions;

use App\Shared\Exceptions\BusinessException;
use Symfony\Component\HttpFoundation\Response;

/** Only companies waiting for review can be approved or rejected. */
final class OrganizationNotPending extends BusinessException
{
    protected string $errorCode = 'organization_not_pending';

    protected int $status = Response::HTTP_CONFLICT;

    public function __construct()
    {
        parent::__construct(__('api.organizations.not_pending'));
    }
}
