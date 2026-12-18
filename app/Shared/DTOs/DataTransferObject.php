<?php

namespace App\Shared\DTOs;

use Illuminate\Support\Str;

/**
 * Base for immutable DTOs passed from FormRequests to Actions.
 *
 * Example:
 *   final readonly class RegisterCompanyData extends DataTransferObject {
 *       public function __construct(public string $companyName, public string $adminPhone) {}
 *   }
 *   $data->toArray(); // ['company_name' => ..., 'admin_phone' => ...]
 */
abstract readonly class DataTransferObject
{
    /**
     * Snake_case array, ready for Eloquent mass assignment. Null values are kept.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $result = [];

        foreach (get_object_vars($this) as $property => $value) {
            $result[Str::snake($property)] = $value instanceof self ? $value->toArray() : $value;
        }

        return $result;
    }

    /**
     * Same as toArray() but without null values (useful for partial updates).
     *
     * @return array<string, mixed>
     */
    public function toFilledArray(): array
    {
        return array_filter($this->toArray(), fn (mixed $value) => $value !== null);
    }
}
