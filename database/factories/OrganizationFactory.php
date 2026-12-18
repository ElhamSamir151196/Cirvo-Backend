<?php

namespace Database\Factories;

use App\Modules\Organization\Enums\ExpectedStudents;
use App\Modules\Organization\Enums\OrganizationStatus;
use App\Modules\Organization\Models\Organization;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Organization>
 */
class OrganizationFactory extends Factory
{
    protected $model = Organization::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->unique()->company(),
            'status' => OrganizationStatus::Active,
            'expected_students' => ExpectedStudents::UpTo50,
            'timezone' => 'Africa/Cairo',
            'locale' => 'en',
            'terms_accepted_at' => now(),
        ];
    }

    public function pending(): static
    {
        return $this->state(fn () => ['status' => OrganizationStatus::Pending]);
    }

    public function rejected(): static
    {
        return $this->state(fn () => ['status' => OrganizationStatus::Rejected]);
    }

    public function suspended(): static
    {
        return $this->state(fn () => ['status' => OrganizationStatus::Suspended]);
    }
}
