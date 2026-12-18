<?php

namespace App\Modules\Organization\Enums;

enum OrganizationStatus: string
{
    /** Registered, waiting for a platform admin to approve it. */
    case Pending = 'pending';

    case Active = 'active';

    /** Registration was not approved. */
    case Rejected = 'rejected';

    /** Blocked by the platform (e.g. unpaid). */
    case Suspended = 'suspended';
}
