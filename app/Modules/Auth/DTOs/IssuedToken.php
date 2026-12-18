<?php

namespace App\Modules\Auth\DTOs;

use App\Models\PersonalAccessToken;
use App\Models\User;
use App\Shared\DTOs\DataTransferObject;

/** Result of a successful sign-in. The plain-text token is shown to the client once and never stored. */
final readonly class IssuedToken extends DataTransferObject
{
    public function __construct(
        public User $user,
        public string $plainTextToken,
        public PersonalAccessToken $accessToken,
    ) {}
}
