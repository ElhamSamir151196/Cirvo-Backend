<?php

namespace App\Shared\Integrations\Media;

use App\Shared\Integrations\Media\Contracts\MediaGateway;
use App\Shared\Integrations\Media\Drivers\LiveKitMediaGateway;
use Illuminate\Http\Client\Factory as Http;
use Illuminate\Support\Manager;

/**
 * Factory for media drivers (Laravel Manager pattern), like SmsManager.
 *
 *   app(MediaManager::class)->driver()   // default from config('media.default')
 */
final class MediaManager extends Manager
{
    public function getDefaultDriver(): string
    {
        return (string) $this->config->get('media.default', 'livekit');
    }

    protected function createLivekitDriver(): MediaGateway
    {
        return new LiveKitMediaGateway($this->container->make(Http::class), (array) $this->config->get('media.drivers.livekit'));
    }
}
