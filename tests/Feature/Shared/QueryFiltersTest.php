<?php

use App\Shared\Tenancy\TenantContext;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Tests\Fixtures\TenantNote;
use Tests\Fixtures\TenantNoteFilters;

beforeEach(function () {
    TenantNote::createTable();
    app(TenantContext::class)->set((string) Str::uuid7());

    TenantNote::create(['name' => 'Alpha review', 'status' => 'open', 'created_at' => '2026-12-01 10:00:00']);
    TenantNote::create(['name' => 'Beta planning', 'status' => 'closed', 'created_at' => '2026-12-10 10:00:00']);
    TenantNote::create(['name' => 'Gamma review', 'status' => 'archived', 'created_at' => '2026-12-20 10:00:00']);
});

function filtered(array $query): array
{
    $filters = TenantNoteFilters::fromRequest(Request::create('/', 'GET', $query));

    return TenantNote::query()->filter($filters)->pluck('name')->all();
}

it('filters by exact value and by a comma-separated list', function () {
    expect(filtered(['filter' => ['status' => 'open']]))->toBe(['Alpha review'])
        ->and(filtered(['filter' => ['status' => 'open,closed'], 'sort' => 'name']))->toBe(['Alpha review', 'Beta planning']);
});

it('searches case-insensitively', function () {
    expect(filtered(['filter' => ['search' => 'REVIEW'], 'sort' => 'name']))->toBe(['Alpha review', 'Gamma review']);
});

it('filters by an inclusive date range', function () {
    expect(filtered(['filter' => ['date_from' => '2026-12-10', 'date_to' => '2026-12-10']]))->toBe(['Beta planning']);
});

it('sorts by allowed fields and defaults to newest first', function () {
    expect(filtered(['sort' => '-name']))->toBe(['Gamma review', 'Beta planning', 'Alpha review'])
        ->and(filtered([]))->toBe(['Gamma review', 'Beta planning', 'Alpha review']);
});

it('ignores unknown filters and sort fields', function () {
    expect(filtered(['filter' => ['organization_id' => 'x', 'password' => 'y'], 'sort' => 'password']))->toHaveCount(3);
});
