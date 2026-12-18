<?php

namespace App\Shared\Integrations\Sms\Drivers;

use App\Shared\Integrations\Sms\Contracts\SmsGateway;
use App\Shared\Integrations\Sms\SmsMessage;
use App\Shared\Integrations\Sms\SmsResult;
use Illuminate\Support\Facades\Log;

/**
 * Development driver: writes the message to the log instead of sending it
 * (read OTP codes from storage/logs/laravel.log or Telescope).
 */
final class LogSmsGateway implements SmsGateway
{
    public function __construct(private readonly ?string $channel = null) {}

    public function send(SmsMessage $message): SmsResult
    {
        Log::channel($this->channel)->info('[SMS] to '.$message->to.': '.$message->text);

        return new SmsResult('log');
    }
}
