<?php

namespace App\Modules\Organization\Repositories\Contracts;

use App\Modules\Organization\Models\Organization;
use App\Shared\Repositories\Contracts\RepositoryInterface;

/**
 * @extends RepositoryInterface<Organization>
 */
interface OrganizationRepositoryInterface extends RepositoryInterface
{
    public function findBySlug(string $slug): ?Organization;
}
