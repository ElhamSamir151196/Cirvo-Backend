<?php

namespace App\Shared\Integrations\Drive;

/** Why a drive request failed. Stored on recordings and sent to clients. */
enum DriveFailure: string
{
    /** The account's access was removed or expired: it has to be connected again. */
    case Revoked = 'drive_revoked';
    case Full = 'drive_full';
    /** The provider refuses: missing permission, API not enabled… */
    case Denied = 'drive_denied';
    /** Network problems, rate limits, provider errors: try again later. */
    case Temporary = 'drive_unavailable';
}
