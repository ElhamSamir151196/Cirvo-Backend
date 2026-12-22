<?php

namespace App\Shared\Integrations\Drive;

final readonly class UploadState
{
    /** @param  ?string  $fileId  known once complete */
    public function __construct(public int $uploadedBytes, public bool $complete, public ?string $fileId = null) {}
}
