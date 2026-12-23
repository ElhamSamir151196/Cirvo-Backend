<?php

namespace App\Modules\Admission\Exceptions;

use App\Shared\Exceptions\BusinessException;
use Symfony\Component\HttpFoundation\Response;

/** Another admin answered first. */
final class EntryAlreadyDecided extends BusinessException
{
    protected string $errorCode = 'entry_already_decided';

    protected int $status = Response::HTTP_CONFLICT;

    public function __construct()
    {
        parent::__construct(__('api.entry.already_decided'));
    }
}
