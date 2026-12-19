<?php

namespace App\Shared\Integrations\Media;

/** Tracks a participant can publish. Screen sharing includes the shared tab's audio. */
enum MediaSource: string
{
    case Microphone = 'microphone';
    case Camera = 'camera';
    case ScreenShare = 'screen_share';
}
