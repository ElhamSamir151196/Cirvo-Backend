<?php

use App\Models\User;
use App\Modules\Member\Models\Invitation;
use App\Modules\Organization\Enums\OrganizationRole;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;

beforeEach(function (): void {
    Queue::fake();
    [$this->organization, $this->admin] = ownedOrganization();
    Sanctum::actingAs($this->admin);
    $this->input = ['name' => 'Layla Mansour', 'phone' => '01055550101', 'country_code' => 'EG', 'password' => 'first-pass-1', 'role' => 'mentor'];
});

it('adds a member who must choose their own password first', function (): void {
    $this->postJson('/api/v1/invitations', ['phones' => ['01055550101'], 'role' => 'student'])->assertSuccessful();
    $this->postJson('/api/v1/members', $this->input)->assertCreated()
        ->assertJsonPath('data.role', 'mentor')->assertJsonPath('data.user.phone', '+201055550101')->assertJsonMissing(['password' => 'first-pass-1']);
    expect(Invitation::query()->withoutGlobalScopes()->sole()->status->value)->toBe('revoked');

    $this->app['auth']->forgetGuards();
    $login = fn (string $password) => $this->postJson('/api/v1/auth/login', ['phone' => '01055550101', 'password' => $password]);
    $phone = $login('first-pass-1')->assertOk()->assertJsonPath('data.user.must_change_password', true)->json('data.token');
    $laptop = $login('first-pass-1')->json('data.token');

    $this->withToken($laptop)->getJson('/api/v1/workspaces')->assertForbidden()->assertJsonPath('code', 'password_change_required');
    $change = fn (array $input) => $this->withToken($laptop)->putJson('/api/v1/auth/password', $input);
    $change(['current_password' => 'wrong-pass', 'password' => 'my-own-pass-2', 'password_confirmation' => 'my-own-pass-2'])->assertStatus(422)->assertJsonValidationErrors('current_password');
    $change(['current_password' => 'first-pass-1', 'password' => 'first-pass-1', 'password_confirmation' => 'first-pass-1'])->assertStatus(422)->assertJsonValidationErrors('password');
    $change(['current_password' => 'first-pass-1', 'password' => 'my-own-pass-2', 'password_confirmation' => 'my-own-pass-2'])->assertOk()->assertJsonPath('data.revoked', 1);

    $this->app['auth']->forgetGuards();
    $this->withToken($laptop)->getJson('/api/v1/workspaces')->assertOk();
    $this->app['auth']->forgetGuards();
    $this->withToken($phone)->getJson('/api/v1/auth/me')->assertUnauthorized();
    $this->app['auth']->forgetGuards();
    $login('first-pass-1')->assertStatus(422);
    $login('my-own-pass-2')->assertOk()->assertJsonPath('data.user.must_change_password', false);
});

it('never touches an existing account, and makes no admins', function (): void {
    $existing = User::factory()->create(['phone' => '+201055550101', 'name' => 'Someone Else']);
    $before = $existing->fresh()->password;

    $this->postJson('/api/v1/members', $this->input)->assertStatus(422)->assertJsonValidationErrors('phone');
    $this->postJson('/api/v1/members', [...$this->input, 'phone' => '01055550102', 'role' => 'admin'])->assertStatus(422)->assertJsonValidationErrors('role');
    $this->postJson('/api/v1/members', [...$this->input, 'phone' => '01055550102', 'password' => 'short'])->assertStatus(422)->assertJsonValidationErrors('password');
    expect($existing->fresh()->password)->toBe($before);

    Sanctum::actingAs(memberOf($this->organization, OrganizationRole::Mentor));
    $this->postJson('/api/v1/members', [...$this->input, 'phone' => '01055550102'])->assertForbidden();
});
