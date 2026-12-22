<?php

namespace App\Shared\Integrations\Drive;

use Illuminate\Support\Carbon;

final readonly class DriveToken
{
    public function __construct(public string $value, public Carbon $expiresAt) {}
}
