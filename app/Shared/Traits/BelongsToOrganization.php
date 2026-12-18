<?php

namespace App\Shared\Traits;

use App\Shared\Tenancy\OrganizationScope;
use App\Shared\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Model;

/**
 * Makes a model tenant-owned:
 *  - every query is filtered by the current organization (OrganizationScope),
 *  - organization_id is filled automatically on create from TenantContext.
 *
 * Requires an `organization_id` uuid column.
 */
trait BelongsToOrganization
{
    public static function bootBelongsToOrganization(): void
    {
        static::addGlobalScope(new OrganizationScope);

        static::creating(function (Model $model): void {
            if (blank($model->getAttribute('organization_id'))) {
                $model->setAttribute('organization_id', app(TenantContext::class)->id());
            }
        });
    }
}
