<?php

namespace App\Modules\Auth\DTOs;

use App\Modules\Organization\Enums\ExpectedStudents;
use App\Shared\DTOs\DataTransferObject;

final readonly class RegisterCompanyData extends DataTransferObject
{
    public function __construct(
        public string $companyName,
        public string $adminName,
        /** E.164 */
        public string $phone,
        public string $password,
        public ExpectedStudents $expectedStudents,
        public string $locale,
    ) {}
}
