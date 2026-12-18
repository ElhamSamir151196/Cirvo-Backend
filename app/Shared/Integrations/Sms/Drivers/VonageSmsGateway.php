<?php

namespace App\Shared\Integrations\Sms\Drivers;

use App\Shared\Integrations\Sms\Contracts\SmsGateway;
use App\Shared\Integrations\Sms\Exceptions\SmsSendingFailed;
use App\Shared\Integrations\Sms\SmsMessage;
use App\Shared\Integrations\Sms\SmsResult;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory as Http;

/**
 * Adapter for the Vonage SMS API (https://developer.vonage.com/en/api-reference/sms).
 *
 * Success when every entry in "messages" has status "0".
 */
final class VonageSmsGateway implements SmsGateway
{
    /**
     * @param  array{url: string, key: ?string, secret: ?string, from: string, timeout: int}  $config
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
                ->post($this->config['url'], array_filter([
                    'api_key' => $this->config['key'],
                    'api_secret' => $this->config['secret'],
                    'from' => $this->config['from'],
                    'to' => $message->toDigits(),
                    'text' => $message->text,
                    'type' => $message->isUnicode() ? 'unicode' : null,
                ]));
        } catch (ConnectionException $e) {
            throw SmsSendingFailed::fromProvider('vonage', $e->getMessage());
        }

        /** @var array<string, mixed> $body */
        $body = $response->json() ?? [];
        /** @var array<int, array<string, mixed>> $messages */
        $messages = $body['messages'] ?? [];

        $failed = $messages === [] || collect($messages)->contains(fn (array $m) => (string) ($m['status'] ?? '') !== '0');

        if (! $response->successful() || $failed) {
            throw SmsSendingFailed::fromProvider('vonage', 'unexpected response', $body);
        }

        return new SmsResult('vonage', (string) ($messages[0]['message-id'] ?? ''), $body);
    }
}
