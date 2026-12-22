<?php

namespace App\Shared\Integrations\Drive;

use App\Shared\Integrations\Drive\Contracts\DriveGateway;
use App\Shared\Integrations\Drive\Drivers\GoogleDriveGateway;
use Illuminate\Http\Client\Factory as Http;
use Illuminate\Support\Manager;

/** Factory for drive providers (Laravel Manager pattern), like SmsManager and MediaManager. */
final class DriveManager extends Manager
{
    public function getDefaultDriver(): string
    {
        return (string) $this->config->get('drive.default', 'google');
    }

    protected function createGoogleDriver(): DriveGateway
    {
        return new GoogleDriveGateway($this->container->make(Http::class), (array) $this->config->get('drive.drivers.google'));
    }
}
