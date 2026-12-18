<?php

namespace App\Shared\Exceptions;

use RuntimeException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Base class for expected business-rule failures (e.g. "phone already registered",
 * "subscription limit reached"). Rendered as the standard error envelope by bootstrap/app.php.
 *
 * Subclasses define a stable machine-readable `$errorCode` that web and mobile can switch on.
 */
abstract class BusinessException extends RuntimeException
{
    protected string $errorCode = 'business_error';

    protected int $status = Response::HTTP_UNPROCESSABLE_ENTITY;

    public function errorCode(): string
    {
        return $this->errorCode;
    }

    public function status(): int
    {
        return $this->status;
    }
}
