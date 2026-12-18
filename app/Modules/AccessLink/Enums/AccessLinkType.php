<?php

namespace App\Modules\AccessLink\Enums;

/**
 * Link types of SRS §4.3. Member invitations are the SMS invitations of the Member module.
 */
enum AccessLinkType: string
{
    /** Points members to a workspace; sign-in and membership are still required. */
    case Private = 'private';

    /** Lets people in as guests (no account) with limited permissions, a cap and an expiry. */
    case Guest = 'guest';

    /** Signs one specific member in, once, for a short time. */
    case Passwordless = 'passwordless';

    /** URL path prefix on the web app. */
    public function pathPrefix(): string
    {
        return match ($this) {
            self::Private => 'w',
            self::Guest => 'g',
            self::Passwordless => 'p',
        };
    }
}
