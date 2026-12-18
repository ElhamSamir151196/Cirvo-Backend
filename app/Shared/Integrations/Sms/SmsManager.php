<?php

namespace App\Shared\Integrations\Sms;

use App\Shared\Integrations\Sms\Contracts\SmsGateway;
use App\Shared\Integrations\Sms\Drivers\LogSmsGateway;
use App\Shared\Integrations\Sms\Drivers\SmsMisrGateway;
use App\Shared\Integrations\Sms\Drivers\VonageSmsGateway;
use Illuminate\Http\Client\Factory as Http;
use Illuminate\Support\Manager;

/**
 * Factory for SMS drivers (Laravel Manager pattern).
 *
 *   app(SmsManager::class)->driver()            // default from config('sms.default')
 *   app(SmsManager::class)->driver('vonage')    // explicit provider
 *
 * To add a provider: implement SmsGateway, add create{StudlyName}Driver() here, add its config.
 */
final class SmsManager extends Manager
{
    public function getDefaultDriver(): string
    {
        return (string) $this->config->get('sms.default', 'log');
    }

    protected function createLogDriver(): SmsGateway
    {
        return new LogSmsGateway($this->config->get('sms.drivers.log.channel'));
    }

    protected function createSmsMisrDriver(): SmsGateway
    {
        return new SmsMisrGateway($this->container->make(Http::class), $this->config->get('sms.drivers.sms_misr'));
    }

    protected function createVonageDriver(): SmsGateway
    {
        return new VonageSmsGateway($this->container->make(Http::class), $this->config->get('sms.drivers.vonage'));
    }
}
