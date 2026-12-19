<?php

namespace App\Modules\Organization\Repositories;

use App\Modules\Organization\Models\Organization;
use App\Modules\Organization\Repositories\Contracts\OrganizationRepositoryInterface;
use App\Shared\Filters\QueryFilters;
use App\Shared\Repositories\EloquentRepository;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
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

    public function paginateForPlatform(QueryFilters $filters, int $perPage = 15): LengthAwarePaginator
    {
        return $filters->apply($this->query()->withCount('memberships as members_count'))
            ->paginate(min(max($perPage, 1), 100));
    }
}
