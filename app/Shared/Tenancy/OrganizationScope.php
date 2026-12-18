<?php

namespace App\Shared\Tenancy;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

/**
 * Global scope: every query on a tenant model is limited to the current organization.
 *
 * Fails CLOSED: with no organization in context the query returns nothing,
 * so a forgotten middleware can never leak another company's data.
 * Platform-level code must opt out explicitly with ->withoutGlobalScope(OrganizationScope::class).
 */
final class OrganizationScope implements Scope
{
    public function apply(Builder $builder, Model $model): void
    {
        $organizationId = app(TenantContext::class)->id();
        $column = $model->qualifyColumn('organization_id');

        $organizationId === null
            ? $builder->whereRaw('1 = 0')
            : $builder->where($column, $organizationId);
    }
}
