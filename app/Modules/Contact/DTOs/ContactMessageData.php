<?php

namespace App\Modules\Contact\DTOs;

use App\Modules\Contact\Enums\TeamSize;

final readonly class ContactMessageData
{
    public function __construct(
        public string $name,
        public ?string $organization,
        public string $email,
        public ?string $phone,
        public TeamSize $teamSize,
        public string $message,
        public string $locale,
        public ?string $ip,
    ) {}
}
