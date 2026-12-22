<?php

namespace App\Shared\Integrations\Drive;

/** What the provider tells us after someone agreed to connect their drive. */
final readonly class DriveAccount
{
    public function __construct(
        public string $email,
        public string $refreshToken,
        public DriveToken $token,
    ) {}
}
