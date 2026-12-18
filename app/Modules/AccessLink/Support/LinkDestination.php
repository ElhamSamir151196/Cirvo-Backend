<?php

namespace App\Modules\AccessLink\Support;

use App\Modules\AccessLink\Models\AccessLink;

/** Where a link takes people: organization, workspace and (optional) room, by slug for web URLs. */
final class LinkDestination
{
    /**
     * @return array<string, mixed>
     */
    public static function of(AccessLink $link): array
    {
        return [
            'organization' => ['id' => $link->organization->id, 'name' => $link->organization->name, 'slug' => $link->organization->slug],
            'workspace' => ['id' => $link->workspace->id, 'name' => $link->workspace->name, 'slug' => $link->workspace->slug],
            'room' => $link->room === null ? null : ['id' => $link->room->id, 'name' => $link->room->name, 'slug' => $link->room->slug],
        ];
    }
}
