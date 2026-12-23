<?php

namespace App\Modules\Admission\Exceptions;

use App\Shared\Exceptions\BusinessException;
use Symfony\Component\HttpFoundation\Response;

/** The member may already enter the room: connect with a fresh world ticket. */
final class EntryNotNeeded extends BusinessException
{
    protected string $errorCode = 'entry_not_needed';

    protected int $status = Response::HTTP_CONFLICT;

    public function __construct()
    {
        parent::__construct(__('api.entry.not_needed'));
    }
}
