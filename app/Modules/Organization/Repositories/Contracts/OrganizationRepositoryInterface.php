<?php

namespace App\Modules\Organization\Repositories\Contracts;

use App\Modules\Organization\Models\Organization;
use App\Shared\Filters\QueryFilters;
use App\Shared\Repositories\Contracts\RepositoryInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

/**
 * @extends RepositoryInterface<Organization>
 */
interface OrganizationRepositoryInterface extends RepositoryInterface
{
    public function findBySlug(string $slug): ?Organization;

    /**
     * Platform list: every company with its owner and member count.
     *
     * @return LengthAwarePaginator<int, Organization>
     */
    public function paginateForPlatform(QueryFilters $filters, int $perPage = 15): LengthAwarePaginator;
}
