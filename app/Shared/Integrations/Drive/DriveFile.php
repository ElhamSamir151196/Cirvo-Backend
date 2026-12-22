<?php

namespace App\Shared\Integrations\Drive;

final readonly class DriveFile
{
    public function __construct(public string $id, public string $url, public ?int $size) {}
}
