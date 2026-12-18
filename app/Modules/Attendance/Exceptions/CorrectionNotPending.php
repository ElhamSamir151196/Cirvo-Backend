<?php

namespace App\Modules\Attendance\Exceptions;

use App\Shared\Exceptions\BusinessException;
use Symfony\Component\HttpFoundation\Response;

final class CorrectionNotPending extends BusinessException
{
    protected string $errorCode = 'correction_not_pending';

    protected int $status = Response::HTTP_CONFLICT;

    public function __construct()
    {
        parent::__construct(__('api.attendance.request_decided'));
    }
}
