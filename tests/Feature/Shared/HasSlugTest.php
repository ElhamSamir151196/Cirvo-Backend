<?php

use App\Shared\Tenancy\TenantContext;
use Illuminate\Support\Str;
use Tests\Fixtures\TenantNote;

beforeEach(function () {
    TenantNote::createTable();

    $this->orgA = (string) Str::uuid7();
    $this->orgB = (string) Str::uuid7();
    app(TenantContext::class)->set($this->orgA);
});

it('generates a slug from the name', function () {
    expect(TenantNote::create(['name' => 'Meeting Room'])->slug)->toBe('meeting-room');
});

it('adds a numeric suffix when the slug is taken in the same scope', function () {
    TenantNote::create(['name' => 'Meeting Room']);

    expect(TenantNote::create(['name' => 'Meeting Room'])->slug)->toBe('meeting-room-2')
        ->and(TenantNote::create(['name' => 'meeting room'])->slug)->toBe('meeting-room-3');
});

it('allows the same slug in a different scope (another organization)', function () {
    TenantNote::create(['name' => 'Meeting Room']);

    $other = app(TenantContext::class)->runAs($this->orgB, fn () => TenantNote::create(['name' => 'Meeting Room']));

    expect($other->slug)->toBe('meeting-room');
});

it('produces a url-safe slug for Arabic names', function () {
    $slug = TenantNote::create(['name' => 'غرفة الاجتماعات'])->slug;

    expect($slug)->not->toBe('')
        ->and($slug)->toMatch('/^[a-z0-9-]+$/');
});

it('keeps the slug when the name changes', function () {
    $note = TenantNote::create(['name' => 'Meeting Room']);

    $note->update(['name' => 'Board Room']);

    expect($note->fresh()->slug)->toBe('meeting-room');
});
