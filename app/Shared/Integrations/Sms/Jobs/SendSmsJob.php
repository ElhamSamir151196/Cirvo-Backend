<?php

namespace App\Shared\Integrations\Sms\Jobs;

use App\Shared\Integrations\Sms\Contracts\SmsGateway;
use App\Shared\Integrations\Sms\SmsMessage;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Sends an SMS in the background so HTTP responses stay fast.
 * Transient provider failures are retried with backoff.
 */
final class SendSmsJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @var array<int, int> seconds between retries */
    public array $backoff = [10, 30, 90];

    public function __construct(public readonly SmsMessage $message)
    {
        $this->afterCommit();
    }

    public function handle(SmsGateway $gateway): void
    {
        $gateway->send($this->message);
    }
}
