<?php

namespace App\Modules\AccessLink\DTOs;

use App\Modules\AccessLink\Models\AccessLink;

/** A new link plus its full URL. For secret links this is the only time the URL is known. */
final readonly class IssuedLink
{
    public function __construct(
        public AccessLink $link,
        public string $url,
    ) {}
}
