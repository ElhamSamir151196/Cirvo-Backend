<?php

namespace App\Shared\Integrations\Drive\Exceptions;

use App\Shared\Integrations\Drive\DriveFailure;
use RuntimeException;
use Throwable;

final class DriveRequestFailed extends RuntimeException
{
    public function __construct(public readonly DriveFailure $reason, string $message, ?Throwable $previous = null)
    {
        parent::__construct($message, previous: $previous);
    }
}
