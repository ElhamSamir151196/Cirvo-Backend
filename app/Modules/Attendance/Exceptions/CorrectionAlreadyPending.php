<?php

namespace App\Modules\Attendance\Exceptions;

use App\Shared\Exceptions\BusinessException;
use Symfony\Component\HttpFoundation\Response;

final class CorrectionAlreadyPending extends BusinessException
{
    protected string $errorCode = 'correction_already_pending';

    protected int $status = Response::HTTP_CONFLICT;

    public function __construct()
    {
        parent::__construct(__('api.attendance.request_pending'));
    }
}
