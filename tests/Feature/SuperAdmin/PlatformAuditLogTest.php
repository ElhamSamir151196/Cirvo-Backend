<?php

use App\Models\User;
use App\Modules\Organization\Models\Organization;
use App\Modules\SuperAdmin\Enums\PlatformAuditAction;
use App\Modules\SuperAdmin\Models\PlatformAuditLog;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    $this->superAdmin = User::factory()->create(['name' => 'Ops']);
    $this->superAdmin->forceFill(['is_super_admin' => true])->save();
});

it('lists platform actions newest first with filters', function () {
    $organization = Organization::factory()->create(['name' => 'Bright Academy']);
    $user = User::factory()->create(['name' => 'Omar']);

    PlatformAuditLog::query()->forceCreate(['actor_id' => $this->superAdmin->id, 'actor_name' => 'Ops', 'action' => PlatformAuditAction::OrganizationSuspended, 'organization_id' => $organization->id, 'reason' => 'Unpaid', 'created_at' => now()->subMinute()]);
    PlatformAuditLog::query()->create(['actor_id' => $this->superAdmin->id, 'actor_name' => 'Ops', 'action' => PlatformAuditAction::UserSuspended, 'target_user_id' => $user->id]);
    Sanctum::actingAs($this->superAdmin);

    $this->getJson('/api/v1/platform/audit-logs')
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('data.0.action', 'user.suspended')
        ->assertJsonPath('data.0.target_user.name', 'Omar')
        ->assertJsonPath('data.1.organization.name', 'Bright Academy')
        ->assertJsonPath('data.1.reason', 'Unpaid');

    $this->getJson("/api/v1/platform/audit-logs?filter[organization_id]={$organization->id}")->assertJsonCount(1, 'data');
    $this->getJson('/api/v1/platform/audit-logs?filter[action]=user.suspended')->assertJsonCount(1, 'data');
    $this->getJson('/api/v1/platform/audit-logs?filter[target_user_id]=not-a-uuid')->assertOk()->assertJsonCount(0, 'data');
});

it('is append-only', function () {
    $entry = PlatformAuditLog::query()->create(['action' => PlatformAuditAction::UserSuspended]);

    expect(fn () => $entry->update(['reason' => 'edited']))->toThrow(LogicException::class)
        ->and(fn () => $entry->delete())->toThrow(LogicException::class);
});

it('is closed to everyone except super admins', function () {
    Sanctum::actingAs(User::factory()->create());

    $this->getJson('/api/v1/platform/audit-logs')->assertForbidden();
});
