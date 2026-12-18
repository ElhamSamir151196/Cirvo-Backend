<?php

use App\Models\User;
use App\Modules\Organization\Enums\OrganizationRole;
use App\Modules\Organization\Enums\OrganizationStatus;
use App\Modules\Organization\Models\Organization;
use App\Shared\Integrations\Sms\Jobs\SendSmsJob;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    Queue::fake();
    $this->superAdmin = User::factory()->create();
    $this->superAdmin->forceFill(['is_super_admin' => true])->save();
});

function pendingCompany(string $name = 'Bright Academy'): Organization
{
    $organization = Organization::factory()->pending()->create(['name' => $name]);
    $owner = memberOf($organization, OrganizationRole::Admin, ['phone' => '+201001234567']);
    $organization->forceFill(['owner_id' => $owner->id])->save();

    return $organization;
}

it('lists companies with filters', function () {
    pendingCompany('Bright Academy');
    Organization::factory()->create(['name' => 'Active Co']);
    Sanctum::actingAs($this->superAdmin);

    $this->getJson('/api/v1/platform/organizations?filter[status]=pending')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.name', 'Bright Academy')
        ->assertJsonPath('data.0.owner.phone', '+201001234567')
        ->assertJsonPath('meta.pagination.total', 1);

    $this->getJson('/api/v1/platform/organizations?filter[search]=active')->assertJsonCount(1, 'data');
});

it('approves a company so its admin can sign in', function () {
    $organization = pendingCompany();
    Sanctum::actingAs($this->superAdmin);

    $this->postJson("/api/v1/platform/organizations/{$organization->slug}/approve")
        ->assertOk()
        ->assertJsonPath('data.status', 'active');

    expect($organization->fresh()->status)->toBe(OrganizationStatus::Active)
        ->and($organization->fresh()->approved_at)->not->toBeNull();
    Queue::assertPushed(SendSmsJob::class, fn (SendSmsJob $job) => $job->message->to === '+201001234567'
        && str_contains($job->message->text, 'approved'));

    $this->app['auth']->forgetGuards();
    $this->postJson('/api/v1/auth/login', ['phone' => '01001234567', 'password' => 'password'])->assertOk();
});

it('rejects a company with a reason', function () {
    $organization = pendingCompany();
    Sanctum::actingAs($this->superAdmin);

    $this->postJson("/api/v1/platform/organizations/{$organization->slug}/reject", ['reason' => ''])
        ->assertUnprocessable()->assertJsonValidationErrors('reason');

    $this->postJson("/api/v1/platform/organizations/{$organization->slug}/reject", ['reason' => 'Could not verify the company'])
        ->assertOk()
        ->assertJsonPath('data.status', 'rejected')
        ->assertJsonPath('data.rejection_reason', 'Could not verify the company');
});

it('only reviews pending companies', function () {
    $organization = Organization::factory()->create();
    Sanctum::actingAs($this->superAdmin);

    $this->postJson("/api/v1/platform/organizations/{$organization->slug}/approve")
        ->assertStatus(409)
        ->assertJsonPath('code', 'organization_not_pending');
});

it('is closed to everyone except super admins', function () {
    $organization = pendingCompany();
    Sanctum::actingAs(memberOf(Organization::factory()->create(), OrganizationRole::Admin));

    $this->getJson('/api/v1/platform/organizations')->assertForbidden()->assertJsonPath('code', 'forbidden');
    $this->postJson("/api/v1/platform/organizations/{$organization->slug}/approve")->assertForbidden();
    expect($organization->fresh()->status)->toBe(OrganizationStatus::Pending);
});

it('creates a super admin from the command line', function () {
    $this->artisan('cirvo:super-admin', ['--phone' => '01005556667', '--name' => 'Ops', '--password' => 'strong-pass-1'])
        ->assertSuccessful();

    expect(User::query()->where('phone', '+201005556667')->sole()->isSuperAdmin())->toBeTrue();
});
