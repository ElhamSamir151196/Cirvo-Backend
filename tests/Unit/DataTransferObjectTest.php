<?php

use App\Shared\DTOs\DataTransferObject;

final readonly class SampleData extends DataTransferObject
{
    public function __construct(
        public string $companyName,
        public ?string $adminEmail = null,
    ) {}
}

it('converts properties to a snake_case array', function () {
    expect((new SampleData('Cirvo Academy', 'admin@example.com'))->toArray())
        ->toBe(['company_name' => 'Cirvo Academy', 'admin_email' => 'admin@example.com']);
});

it('drops null values for partial updates', function () {
    expect((new SampleData('Cirvo Academy'))->toFilledArray())
        ->toBe(['company_name' => 'Cirvo Academy']);
});
