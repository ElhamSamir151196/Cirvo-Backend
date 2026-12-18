<?php

namespace App\Shared\Integrations\Sms\Contracts;

use App\Shared\Integrations\Sms\Exceptions\SmsSendingFailed;
use App\Shared\Integrations\Sms\SmsMessage;
use App\Shared\Integrations\Sms\SmsResult;

/**
 * Strategy interface for every SMS provider.
 *
 * Business code depends only on this interface; the concrete provider
 * (SMS Misr, Vonage, log, ...) is chosen by SmsManager from config('sms.default').
 */
interface SmsGateway
{
    /**
     * @throws SmsSendingFailed
     */
    public function send(SmsMessage $message): SmsResult;
}
