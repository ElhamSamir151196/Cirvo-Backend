<?php

use App\Shared\Integrations\Sms\Contracts\SmsGateway;
use App\Shared\Integrations\Sms\Drivers\LogSmsGateway;
use App\Shared\Integrations\Sms\Drivers\SmsMisrGateway;
use App\Shared\Integrations\Sms\Drivers\VonageSmsGateway;
use App\Shared\Integrations\Sms\Exceptions\SmsSendingFailed;
use App\Shared\Integrations\Sms\SmsManager;
use App\Shared\Integrations\Sms\SmsMessage;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

it('resolves the provider from config (switching provider is config only)', function (string $driver, string $class) {
    config(['sms.default' => $driver]);
    app()->forgetInstance(SmsManager::class);

    expect(app(SmsGateway::class))->toBeInstanceOf($class);
})->with([
    ['log', LogSmsGateway::class],
    ['sms_misr', SmsMisrGateway::class],
    ['vonage', VonageSmsGateway::class],
]);

it('sends through SMS Misr with Arabic detection', function () {
    config(['sms.drivers.sms_misr.username' => 'user', 'sms.drivers.sms_misr.password' => 'pass', 'sms.drivers.sms_misr.sender' => 'token']);
    Http::fake(['smsmisr.com/*' => Http::response(['code' => '1901', 'SMSID' => 7788])]);

    $result = app(SmsManager::class)->driver('sms_misr')->send(new SmsMessage('+201001234567', 'رمزك 1234'));

    expect($result->providerMessageId)->toBe('7788');
    Http::assertSent(fn (Request $request) => $request['mobile'] === '201001234567'
        && $request['language'] === 2
        && $request['environment'] === 2
        && $request['sender'] === 'token');
});

it('fails loudly when SMS Misr rejects the message', function () {
    Http::fake(['smsmisr.com/*' => Http::response(['code' => '1903'])]);

    app(SmsManager::class)->driver('sms_misr')->send(new SmsMessage('+201001234567', 'Hi'));
})->throws(SmsSendingFailed::class);

it('sends through Vonage', function () {
    Http::fake(['rest.nexmo.com/*' => Http::response(['messages' => [['status' => '0', 'message-id' => 'abc']]])]);

    $result = app(SmsManager::class)->driver('vonage')->send(new SmsMessage('+201001234567', 'Hello'));

    expect($result->providerMessageId)->toBe('abc');
    Http::assertSent(fn (Request $request) => $request['to'] === '201001234567' && ! isset($request['type']));
});

it('fails when Vonage reports a non-zero status', function () {
    Http::fake(['rest.nexmo.com/*' => Http::response(['messages' => [['status' => '4', 'error-text' => 'Bad credentials']]])]);

    app(SmsManager::class)->driver('vonage')->send(new SmsMessage('+201001234567', 'Hello'));
})->throws(SmsSendingFailed::class);
