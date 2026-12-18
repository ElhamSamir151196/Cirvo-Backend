<?php

namespace App\Shared\Integrations\Sms;

final readonly class SmsResult
{
    /**
     * @param  array<string, mixed>  $raw  Provider response, kept for troubleshooting.
     */
    public function __construct(
        public string $driver,
        public ?string $providerMessageId = null,
        public array $raw = [],
    ) {}
}
