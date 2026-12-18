<?php

use App\Modules\Audit\Models\AuditLog;
use App\Modules\Organization\Enums\OrganizationRole;
use Laravel\Sanctum\Sanctum;

it('returns defaults for a new organization', function () {
    [, $owner] = ownedOrganization(['name' => 'Mentorship HQ']);
    Sanctum::actingAs($owner);

    $this->getJson('/api/v1/organization/settings')
        ->assertOk()
        ->assertJsonPath('data.name', 'Mentorship HQ')
        ->assertJsonPath('data.timezone', 'Africa/Cairo')
        ->assertJsonPath('data.attendance.grace_period_minutes', 10)
        ->assertJsonPath('data.attendance.minimum_attendance_percent', 80)
        ->assertJsonPath('data.preferences.recording_consent_notice', true);
});

it('saves only the sent fields and audits exactly what changed', function () {
    [$organization, $owner] = ownedOrganization();
    Sanctum::actingAs($owner);

    $this->patchJson('/api/v1/organization/settings', [
        'timezone' => 'Asia/Riyadh',
        'attendance' => ['grace_period_minutes' => 15, 'allow_breaks' => true],
        'preferences' => ['two_factor_required' => true],
    ])->assertOk()
        ->assertJsonPath('data.timezone', 'Asia/Riyadh')
        ->assertJsonPath('data.attendance.grace_period_minutes', 15)
        ->assertJsonPath('data.attendance.heartbeat_interval_seconds', 30)
        ->assertJsonPath('data.preferences.two_factor_required', true);

    $log = AuditLog::query()->withoutGlobalScopes()->where('organization_id', $organization->id)->sole();
    expect($log->action->value)->toBe('settings.updated')
        ->and($log->before)->toBe(['timezone' => 'Africa/Cairo', 'attendance.grace_period_minutes' => 10, 'preferences.two_factor_required' => false])
        ->and($log->after)->toBe(['timezone' => 'Asia/Riyadh', 'attendance.grace_period_minutes' => 15, 'preferences.two_factor_required' => true]);

    // Saving the same values again writes no audit entry.
    $this->patchJson('/api/v1/organization/settings', ['timezone' => 'Asia/Riyadh'])->assertOk();
    expect(AuditLog::query()->withoutGlobalScopes()->count())->toBe(1);
});

it('validates ranges, unknown keys and the time zone', function () {
    [, $owner] = ownedOrganization();
    Sanctum::actingAs($owner);

    $this->patchJson('/api/v1/organization/settings', [
        'timezone' => 'Mars/Olympus',
        'attendance' => ['grace_period_minutes' => 500, 'unknown' => 1],
        'locale' => 'fr',
    ])->assertUnprocessable()->assertJsonValidationErrors(['timezone', 'attendance', 'attendance.grace_period_minutes', 'locale']);
});

it('is admin only', function () {
    [$organization] = ownedOrganization();
    Sanctum::actingAs(memberOf($organization, OrganizationRole::Mentor));

    $this->getJson('/api/v1/organization/settings')->assertForbidden();
    $this->patchJson('/api/v1/organization/settings', ['name' => 'Mine now'])->assertForbidden();
});
