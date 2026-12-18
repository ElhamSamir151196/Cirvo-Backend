<?php

namespace App\Modules\AccessLink\Enums;

/** Computed from the link's columns; never stored. */
enum AccessLinkStatus: string
{
    case Active = 'active';
    case Used = 'used';
    case Expired = 'expired';
    case Revoked = 'revoked';
}
