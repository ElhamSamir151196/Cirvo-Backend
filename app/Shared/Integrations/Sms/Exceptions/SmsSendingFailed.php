<?php

namespace App\Shared\Integrations\Sms\Exceptions;

use RuntimeException;

/** Thrown by a driver when the provider rejects or fails to send a message. Retried by SendSmsJob. */
final class SmsSendingFailed extends RuntimeException
{
    /**
     * @param  array<string, mixed>  $response
     */
    public static function fromProvider(string $driver, string $reason, array $response = []): self
    {
        return new self(sprintf('[%s] SMS sending failed: %s %s', $driver, $reason, json_encode($response)));
    }
}
