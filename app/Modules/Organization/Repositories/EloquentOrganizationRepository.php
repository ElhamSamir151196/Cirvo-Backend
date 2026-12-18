<?php

namespace App\Modules\Organization\Repositories;

use App\Modules\Organization\Models\Organization;
use App\Modules\Organization\Repositories\Contracts\OrganizationRepositoryInterface;
use App\Shared\Repositories\EloquentRepository;
use Illuminate\Database\Eloquent\Builder;

/**
 * @extends EloquentRepository<Organization>
 */
final class EloquentOrganizationRepository extends EloquentRepository implements OrganizationRepositoryInterface
{
    protected function model(): string
    {
        return Organization::class;
    }

    /** @return Builder<Organization> */
    protected function query(): Builder
    {
        return Organization::query()->with('owner');
    }

    public function findBySlug(string $slug): ?Organization
    {
        return $this->query()->where('slug', $slug)->first();
    }
}
