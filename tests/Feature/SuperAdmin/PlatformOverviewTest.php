<?php

use App\Models\User;
use App\Modules\Contact\Models\ContactMessage;
use App\Modules\Organization\Models\Organization;
use App\Shared\Enums\UserStatus;
use Laravel\Sanctum\Sanctum;

it('counts companies, accounts and new contact messages', function () {
    $superAdmin = User::factory()->create();
    $superAdmin->forceFill(['is_super_admin' => true, 'created_at' => now()->subMonth()])->save();
    User::factory()->create()->forceFill(['status' => UserStatus::Suspended])->save();
    Organization::factory()->count(2)->create();
    Organization::factory()->pending()->create();

    $message = ['name' => 'Mona', 'email' => 'mona@example.com', 'team_size' => '16-50', 'message' => 'We would like a demo.', 'locale' => 'en'];
    ContactMessage::query()->forceCreate($message + ['status' => 'new']);
    ContactMessage::query()->forceCreate($message + ['status' => 'handled']);

    $usersTotal = User::query()->count();
    Sanctum::actingAs($superAdmin);

    $this->getJson('/api/v1/platform/overview')
        ->assertOk()
        ->assertJsonPath('data.organizations', ['total' => 3, 'pending' => 1, 'active' => 2, 'rejected' => 0, 'suspended' => 0])
        ->assertJsonPath('data.users', ['total' => $usersTotal, 'active' => $usersTotal - 1, 'suspended' => 1, 'new_last_7_days' => $usersTotal - 1])
        ->assertJsonPath('data.contact_messages.new', 1);
});

it('is for super admins only', function () {
    $this->getJson('/api/v1/platform/overview')->assertUnauthorized();

    [, $owner] = ownedOrganization();
    Sanctum::actingAs($owner);
    $this->getJson('/api/v1/platform/overview')->assertForbidden();
});
