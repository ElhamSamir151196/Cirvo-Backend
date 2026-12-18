<?php

namespace App\Shared\Integrations\Sms\Drivers;

use App\Shared\Integrations\Sms\Contracts\SmsGateway;
use App\Shared\Integrations\Sms\Exceptions\SmsSendingFailed;
use App\Shared\Integrations\Sms\SmsMessage;
use App\Shared\Integrations\Sms\SmsResult;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory as Http;

/**
 * Adapter for SMS Misr (https://smsmisr.com).
 *
 * Request: POST form fields environment, username, password, sender, mobile, language, message.
 * language: 1 = English, 2 = Arabic. Success when response "code" equals the configured success code (1901).
 * Verify field values against the account's integration manual before going live.
 */
final class SmsMisrGateway implements SmsGateway
{
    /**
     * @param  array{url: string, username: ?string, password: ?string, sender: ?string, environment: int, success_code: string, timeout: int}  $config
     */
    public function __construct(
        private readonly Http $http,
        private readonly array $config,
    ) {}

    public function send(SmsMessage $message): SmsResult
    {
        try {
            $response = $this->http
                ->asForm()
                ->timeout($this->config['timeout'])
                ->post($this->config['url'], [
                    'environment' => $this->config['environment'],
                    'username' => $this->config['username'],
                    'password' => $this->config['password'],
                    'sender' => $this->config['sender'],
                    'mobile' => $message->toDigits(),
                    'language' => $message->isUnicode() ? 2 : 1,
                    'message' => $message->text,
                ]);
        } catch (ConnectionException $e) {
            throw SmsSendingFailed::fromProvider('sms_misr', $e->getMessage());
        }

        /** @var array<string, mixed> $body */
        $body = $response->json() ?? [];

        if (! $response->successful() || (string) ($body['code'] ?? '') !== (string) $this->config['success_code']) {
            throw SmsSendingFailed::fromProvider('sms_misr', 'unexpected response', $body);
        }

        return new SmsResult('sms_misr', isset($body['SMSID']) ? (string) $body['SMSID'] : null, $body);
    }
}
