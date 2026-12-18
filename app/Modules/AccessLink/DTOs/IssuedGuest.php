<?php

namespace App\Modules\AccessLink\DTOs;

use App\Modules\AccessLink\Models\GuestSession;

/** A guest session plus its raw token (returned once, kept by the guest's browser). */
final readonly class IssuedGuest
{
    public function __construct(
        public GuestSession $guest,
        public string $token,
    ) {}
}
