<?php

use App\Modules\Audit\Enums\AuditAction;
use App\Modules\Audit\Models\AuditLog;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Organization\Enums\OrganizationRole;
use App\Shared\Tenancy\TenantContext;
use Laravel\Sanctum\Sanctum;

function auditIn(string $organizationId, AuditAction $action, $actor, array $extra = []): AuditLog
{
    return app(TenantContext::class)->runAs($organizationId, fn () => app(AuditLogger::class)->record($action, ...[...$extra, 'actor' => $actor]));
}

it('lists the current organization log, newest first, with filters', function () {
    [$organization, $owner] = ownedOrganization();
    [$other, $otherOwner] = ownedOrganization();

    auditIn($organization->id, AuditAction::TeamCreated, $owner, ['subjectLabel' => 'Frontend']);
    $this->travel(1)->minutes();
    auditIn($organization->id, AuditAction::MemberRoleChanged, $owner, ['subjectLabel' => 'Layla', 'before' => ['role' => 'student'], 'after' => ['role' => 'mentor'], 'reason' => 'Promoted']);
    auditIn($other->id, AuditAction::TeamCreated, $otherOwner);
    Sanctum::actingAs($owner);

    $this->getJson('/api/v1/audit-logs')
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('data.0.action', 'member.role_changed')
        ->assertJsonPath('data.0.actor.name', $owner->name)
        ->assertJsonPath('data.0.before.role', 'student')
        ->assertJsonPath('data.0.after.role', 'mentor')
        ->assertJsonPath('data.0.reason', 'Promoted')
        ->assertJsonPath('data.1.action', 'team.created');

    $this->getJson('/api/v1/audit-logs?filter[action]=team.created')->assertJsonCount(1, 'data');
});

it('is append-only', function () {
    [$organization, $owner] = ownedOrganization();
    $log = auditIn($organization->id, AuditAction::TeamCreated, $owner);

    expect(fn () => $log->update(['reason' => 'edited']))->toThrow(LogicException::class)
        ->and(fn () => $log->delete())->toThrow(LogicException::class);
});

it('requires audit.view', function () {
    [$organization] = ownedOrganization();
    Sanctum::actingAs(memberOf($organization, OrganizationRole::Mentor));

    $this->getJson('/api/v1/audit-logs')->assertForbidden();
});
