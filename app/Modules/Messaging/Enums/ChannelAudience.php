<?php

namespace App\Modules\Messaging\Enums;

use App\Modules\Organization\Enums\OrganizationRole;

/** Who reads a channel (admins with `messages.manage` read every channel). */
enum ChannelAudience: string
{
    case Everyone = 'everyone';
    case Mentors = 'mentors';
    case Students = 'students';

    /** @return array<int, self> audiences a role belongs to */
    public static function of(?OrganizationRole $role): array
    {
        return match ($role) {
            OrganizationRole::Mentor => [self::Everyone, self::Mentors],
            OrganizationRole::Student => [self::Everyone, self::Students],
            default => [self::Everyone],
        };
    }
}
