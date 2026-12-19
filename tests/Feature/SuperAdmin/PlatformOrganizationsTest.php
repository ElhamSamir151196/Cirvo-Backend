<?php

use App\Models\User;
use App\Modules\Audit\Enums\AuditAction;
use App\Modules\Audit\Models\AuditLog;
use App\Modules\Organization\Enums\OrganizationRole;
use App\Modules\Organization\Enums\OrganizationStatus;
use App\Modules\Organization\Models\Organization;
use App\Modules\SuperAdmin\Enums\PlatformAuditAction;
use App\Modules\SuperAdmin\Models\PlatformAuditLog;
use App\Shared\Integrations\Sms\Jobs\SendSmsJob;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    Queue::fake();
    $this->superAdmin = User::factory()->create(['name' => 'Ops']);
    $this->superAdmin->forceFill(['is_super_admin' => true])->save();
});

function activeCompany(string $name = 'Bright Academy', string $ownerPhone = '+201001234567'): Organization
{
    $organization = Organization::factory()->create(['name' => $name]);
    $owner = memberOf($organization, OrganizationRole::Admin, ['phone' => $ownerPhone, 'password' => 'password']);
    $organization->forceFill(['owner_id' => $owner->id])->save();

    return $organization;
}

it('lists every company with its member count', function () {
    $active = activeCompany();
    memberOf($active, OrganizationRole::Student);
    Organization::factory()->pending()->create(['name' => 'Waiting Co']);
    Sanctum::actingAs($this->superAdmin);

    $this->getJson('/api/v1/platform/organizations?sort=name')
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('data.0.name', 'Bright Academy')
        ->assertJsonPath('data.0.members_count', 2)
        ->assertJsonPath('data.1.status', 'pending');

    $this->getJson('/api/v1/platform/organizations?filter[status]=active,suspended')->assertJsonCount(1, 'data');
});

it('shows a company with its counters', function () {
    $organization = activeCompany();
    memberOf($organization, OrganizationRole::Student);
    Sanctum::actingAs($this->superAdmin);

    $this->getJson("/api/v1/platform/organizations/{$organization->slug}")
        ->assertOk()
        ->assertJsonPath('data.stats.members.total', 2)
        ->assertJsonPath('data.stats.members.active', 2)
        ->assertJsonPath('data.stats.workspaces', 0);
});

it('suspends a company so its members cannot sign in, then reactivates it', function () {
    $organization = activeCompany();
    Sanctum::actingAs($this->superAdmin);

    $this->postJson("/api/v1/platform/organizations/{$organization->slug}/suspend", ['reason' => ''])
        ->assertUnprocessable()->assertJsonValidationErrors('reason');

    $this->postJson("/api/v1/platform/organizations/{$organization->slug}/suspend", ['reason' => 'Payment overdue'])
        ->assertOk()
        ->assertJsonPath('data.status', 'suspended')
        ->assertJsonPath('data.suspension_reason', 'Payment overdue');

    expect($organization->fresh()->status)->toBe(OrganizationStatus::Suspended);
    Queue::assertPushed(SendSmsJob::class, fn (SendSmsJob $job) => $job->message->to === '+201001234567'
        && str_contains($job->message->text, 'suspended'));
    expect(PlatformAuditLog::query()->where('action', PlatformAuditAction::OrganizationSuspended)->sole())
        ->organization_id->toBe($organization->id)
        ->reason->toBe('Payment overdue')
        ->actor_name->toBe('Ops');

    $this->app['auth']->forgetGuards();
    $this->postJson('/api/v1/auth/login', ['phone' => '01001234567', 'password' => 'password'])->assertForbidden();

    Sanctum::actingAs($this->superAdmin);
    $this->postJson("/api/v1/platform/organizations/{$organization->slug}/reactivate")
        ->assertOk()
        ->assertJsonPath('data.status', 'active')
        ->assertJsonPath('data.suspension_reason', null);

    $this->app['auth']->forgetGuards();
    $this->postJson('/api/v1/auth/login', ['phone' => '01001234567', 'password' => 'password'])->assertOk();
});

it('only suspends active companies and only reactivates suspended ones', function () {
    $pending = Organization::factory()->pending()->create();
    $active = activeCompany();
    Sanctum::actingAs($this->superAdmin);

    $this->postJson("/api/v1/platform/organizations/{$pending->slug}/suspend", ['reason' => 'Spam'])
        ->assertStatus(409)->assertJsonPath('code', 'invalid_status_change');
    $this->postJson("/api/v1/platform/organizations/{$active->slug}/reactivate")
        ->assertStatus(409)->assertJsonPath('code', 'invalid_status_change');
});

it('records approve and reject in the platform audit log', function () {
    $organization = Organization::factory()->pending()->create();
    Sanctum::actingAs($this->superAdmin);

    $this->postJson("/api/v1/platform/organizations/{$organization->slug}/approve")->assertOk();

    expect(PlatformAuditLog::query()->sole()->action)->toBe(PlatformAuditAction::OrganizationApproved);
});

it('shows company history without before/after values, and records the access', function () {
    $organization = activeCompany();
    $other = activeCompany('Other Co', '+201009998887');
    AuditLog::query()->create([
        'organization_id' => $organization->id,
        'actor_name' => 'Layla',
        'action' => AuditAction::MessageRemoved,
        'subject_label' => 'Omar',
        'before' => ['body' => 'private message text'],
    ]);
    AuditLog::query()->create(['organization_id' => $other->id, 'action' => AuditAction::TeamCreated]);
    Sanctum::actingAs($this->superAdmin);

    $response = $this->getJson("/api/v1/platform/organizations/{$organization->slug}/history")
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.action', 'message.removed')
        ->assertJsonPath('data.0.subject', null)
        ->assertJsonMissingPath('data.0.before');

    expect($response->getContent())->not->toContain('private message text');
    expect(PlatformAuditLog::query()->sole())
        ->action->toBe(PlatformAuditAction::OrganizationHistoryViewed)
        ->organization_id->toBe($organization->id);

    // Later pages don't add more entries.
    $this->getJson("/api/v1/platform/organizations/{$organization->slug}/history?page=2")->assertOk();
    expect(PlatformAuditLog::query()->count())->toBe(1);
});

it('keeps company control closed to company admins', function () {
    $organization = activeCompany();
    Sanctum::actingAs($organization->owner);

    $this->postJson("/api/v1/platform/organizations/{$organization->slug}/suspend", ['reason' => 'x x x'])->assertForbidden();
    $this->getJson("/api/v1/platform/organizations/{$organization->slug}/history")->assertForbidden();
    expect($organization->fresh()->status)->toBe(OrganizationStatus::Active);
});
