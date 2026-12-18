<?php

namespace Tests\Fixtures;

use App\Shared\Traits\BelongsToOrganization;
use App\Shared\Traits\Filterable;
use App\Shared\Traits\HasSlug;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;

/**
 * Test-only tenant model used to exercise the shared traits
 * (tenancy scope, slugs, filters) without depending on real business modules.
 */
class TenantNote extends Model
{
    use BelongsToOrganization, Filterable, HasSlug, HasUuids;

    protected $table = 'tenant_notes';

    protected $guarded = [];

    protected function slugScope(): array
    {
        return ['organization_id'];
    }

    public static function createTable(): void
    {
        Schema::create('tenant_notes', function ($table) {
            $table->uuid('id')->primary();
            $table->uuid('organization_id')->index();
            $table->string('name');
            $table->string('slug');
            $table->string('status')->default('open');
            $table->timestamps();
            $table->unique(['organization_id', 'slug']);
        });
    }
}
