<?php

use App\Shared\Tenancy\OrganizationScope;
use App\Shared\Tenancy\TenantContext;
use Illuminate\Support\Str;
use Tests\Fixtures\TenantNote;

beforeEach(function () {
    TenantNote::createTable();

    $this->orgA = (string) Str::uuid7();
    $this->orgB = (string) Str::uuid7();
    $this->tenant = app(TenantContext::class);
});

it('fills organization_id from the current tenant on create', function () {
    $this->tenant->set($this->orgA);

    $note = TenantNote::create(['name' => 'Standup notes']);

    expect($note->organization_id)->toBe($this->orgA);
});

it('only returns records of the current organization', function () {
    $this->tenant->runAs($this->orgA, fn () => TenantNote::create(['name' => 'A note']));
    $this->tenant->runAs($this->orgB, fn () => TenantNote::create(['name' => 'B note']));

    $this->tenant->set($this->orgA);

    expect(TenantNote::pluck('name')->all())->toBe(['A note']);
});

it('cannot load another organization record even when the id is known (no IDOR)', function () {
    $foreign = $this->tenant->runAs($this->orgB, fn () => TenantNote::create(['name' => 'Secret']));

    $this->tenant->set($this->orgA);

    expect(TenantNote::find($foreign->id))->toBeNull();
});

it('fails closed when no organization is in context', function () {
    $this->tenant->runAs($this->orgA, fn () => TenantNote::create(['name' => 'A note']));

    $this->tenant->clear();

    expect(TenantNote::count())->toBe(0)
        ->and(TenantNote::withoutGlobalScope(OrganizationScope::class)->count())->toBe(1);
});

it('restores the previous tenant after runAs', function () {
    $this->tenant->set($this->orgA);

    $this->tenant->runAs($this->orgB, fn () => null);

    expect($this->tenant->id())->toBe($this->orgA);
});
