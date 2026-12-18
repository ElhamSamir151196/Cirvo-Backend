<?php

use App\Modules\Audit\Models\AuditLog;
use App\Modules\Member\Models\Team;
use App\Modules\Organization\Enums\OrganizationRole;
use App\Modules\Organization\Models\OrganizationMember;
use App\Modules\Schedule\Models\ScheduledSession;
use App\Shared\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Laravel\Sanctum\Sanctum;

/** A valid "New schedule" form. */
function scheduleForm(array $overrides = []): array
{
    return array_merge([
        'title' => 'Frontend cohort',
        'days' => [6, 0], // Saturday, Sunday
        'start_time' => '09:00',
        'end_time' => '13:00',
    ], $overrides);
}

beforeEach(function () {
    // Monday 22 March 2027, 08:00 UTC (10:00 in Cairo).
    $this->travelTo(CarbonImmutable::parse('2027-03-22 08:00:00', 'UTC'));

    [$this->organization, $this->owner] = ownedOrganization(['name' => 'Acme']);
    $this->mentor = memberOf($this->organization, OrganizationRole::Mentor, ['name' => 'Omar']);
    $this->student = memberOf($this->organization, OrganizationRole::Student, ['name' => 'Layla']);
    Sanctum::actingAs($this->owner);
});

it('creates a recurring schedule and generates its sessions with a policy snapshot', function () {
    $id = $this->postJson('/api/v1/schedules', scheduleForm(['user_ids' => [$this->mentor->id, $this->student->id]]))
        ->assertCreated()
        ->assertJsonPath('data.kind', 'recurring')
        ->assertJsonPath('data.timezone', 'Africa/Cairo')
        ->assertJsonPath('data.grace_minutes', 10)               // organization default
        ->assertJsonPath('data.minimum_attendance_percent', 80) // organization default
        ->assertJsonPath('data.starts_on', '2027-03-22')
        ->assertJsonCount(2, 'data.participants.users')
        ->json('data.id');

    // Saturday 27 and Sunday 28 March, nothing on other days.
    $sessions = $this->getJson('/api/v1/schedules/calendar?from=2027-03-22&to=2027-03-28')
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('data.0.date', '2027-03-27')
        ->assertJsonPath('data.0.start_time', '09:00')
        ->assertJsonPath('data.0.starts_at', '2027-03-27T07:00:00Z') // Cairo is UTC+2 in March
        ->assertJsonPath('data.0.members_count', 2)
        ->assertJsonPath('data.0.phase', 'upcoming')
        ->assertJsonPath('data.1.date', '2027-03-28')
        ->json('data');

    expect($sessions[0]['policy'])->toEqual([
        'timezone' => 'Africa/Cairo', 'start_time' => '09:00', 'end_time' => '13:00',
        'grace_minutes' => 10, 'minimum_attendance_percent' => 80, 'break_minutes' => 0,
    ]);

    // The window is filled 8 weeks ahead: 2 sessions a week.
    expect(ScheduledSession::query()->withoutGlobalScopes()->where('schedule_id', $id)->count())->toBe(16);

    $log = AuditLog::query()->withoutGlobalScopes()->where('action', 'schedule.created')->sole();
    expect($log->actor_id)->toBe($this->owner->id)->and($log->after['days'])->toEqual([6, 0]);
});

it('converts local times to UTC across a daylight-saving change', function () {
    // London moves to summer time on Sunday 28 March 2027.
    $this->postJson('/api/v1/schedules', scheduleForm([
        'timezone' => 'Europe/London', 'user_ids' => [$this->student->id],
    ]))->assertCreated();

    $this->getJson('/api/v1/schedules/calendar?from=2027-03-27&to=2027-03-28')
        ->assertJsonPath('data.0.starts_at', '2027-03-27T09:00:00Z') // GMT
        ->assertJsonPath('data.1.starts_at', '2027-03-28T08:00:00Z') // BST, still 09:00 local
        ->assertJsonPath('data.1.start_time', '09:00');
});

it('applies edits forward only: started sessions keep the policy they had', function () {
    $id = $this->postJson('/api/v1/schedules', scheduleForm(['days' => [1, 3], 'user_ids' => [$this->student->id]]))->json('data.id');

    // Monday 22 March 09:00–13:00 Cairo has started (it is 10:00 there).
    $this->putJson("/api/v1/schedules/{$id}", scheduleForm([
        'days' => [1, 3], 'start_time' => '10:00', 'end_time' => '14:00', 'grace_minutes' => 5, 'user_ids' => [$this->student->id],
    ]))->assertOk()->assertJsonPath('data.grace_minutes', 5);

    $this->getJson('/api/v1/schedules/calendar?from=2027-03-22&to=2027-03-24')
        ->assertJsonPath('data.0.date', '2027-03-22')
        ->assertJsonPath('data.0.start_time', '09:00')
        ->assertJsonPath('data.0.policy.grace_minutes', 10)
        ->assertJsonPath('data.0.phase', 'live')
        ->assertJsonPath('data.1.date', '2027-03-24')
        ->assertJsonPath('data.1.start_time', '10:00')
        ->assertJsonPath('data.1.policy.grace_minutes', 5);

    $log = AuditLog::query()->withoutGlobalScopes()->where('action', 'schedule.updated')->sole();
    expect($log->before)->toEqual(['start_time' => '09:00', 'end_time' => '13:00', 'grace_minutes' => 10])
        ->and($log->after)->toEqual(['start_time' => '10:00', 'end_time' => '14:00', 'grace_minutes' => 5]);

    // Removing Wednesday removes upcoming Wednesdays only.
    $this->putJson("/api/v1/schedules/{$id}", scheduleForm(['days' => [1], 'user_ids' => [$this->student->id]]))->assertOk();
    $this->getJson('/api/v1/schedules/calendar?from=2027-03-22&to=2027-03-31')->assertJsonCount(2, 'data'); // Mondays 22 and 29

    // Deleting keeps the started session for reports and removes the rest.
    $this->deleteJson("/api/v1/schedules/{$id}")->assertOk();
    $this->getJson('/api/v1/schedules/calendar?from=2027-03-22&to=2027-03-31')
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.date', '2027-03-22');
    $this->getJson("/api/v1/schedules/{$id}")->assertNotFound();
});

it('skips holidays and brings sessions back when a holiday is removed', function () {
    $this->postJson('/api/v1/schedules', scheduleForm(['user_ids' => [$this->student->id]]))->assertCreated();

    $holiday = $this->postJson('/api/v1/holidays', ['date' => '2027-03-27', 'name' => 'Public holiday'])->assertCreated()->json('data.id');
    $this->postJson('/api/v1/holidays', ['date' => '2027-03-27', 'name' => 'Twice'])->assertJsonValidationErrors('date');

    $this->getJson('/api/v1/schedules/calendar?from=2027-03-22&to=2027-03-28')
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.date', '2027-03-28')
        ->assertJsonPath('meta.holidays.0.name', 'Public holiday');

    $this->deleteJson("/api/v1/holidays/{$holiday}")->assertOk();
    $this->getJson('/api/v1/schedules/calendar?from=2027-03-22&to=2027-03-28')->assertJsonCount(2, 'data');

    expect(AuditLog::query()->withoutGlobalScopes()->whereIn('action', ['holiday.added', 'holiday.removed'])->count())->toBe(2);
});

it('excuses a member with an approved absence and shows it in my sessions', function () {
    $this->postJson('/api/v1/schedules', scheduleForm(['user_ids' => [$this->mentor->id, $this->student->id]]))->assertCreated();

    $absence = $this->postJson('/api/v1/absences', [
        'user_id' => $this->student->id, 'type' => 'leave', 'starts_on' => '2027-03-27', 'ends_on' => '2027-03-27', 'reason' => 'Family trip',
    ])->assertCreated()->assertJsonPath('data.user.name', 'Layla')->json('data.id');

    $this->getJson('/api/v1/schedules/calendar?from=2027-03-27&to=2027-03-28')
        ->assertJsonPath('data.0.excused_count', 1)
        ->assertJsonPath('data.1.excused_count', 0);

    Sanctum::actingAs($this->student);
    $this->getJson('/api/v1/my/sessions?from=2027-03-22&to=2027-03-28')
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('data.0.excused', true)
        ->assertJsonPath('data.1.excused', false);

    Sanctum::actingAs($this->owner);
    $this->deleteJson("/api/v1/absences/{$absence}")->assertOk();
    $this->getJson('/api/v1/schedules/calendar?from=2027-03-27&to=2027-03-27')->assertJsonPath('data.0.excused_count', 0);

    // Absences given before the sessions exist are applied when they are generated.
    $this->postJson('/api/v1/absences', [
        'user_id' => $this->student->id, 'type' => 'sick', 'starts_on' => '2027-09-04', 'ends_on' => '2027-09-05',
    ])->assertCreated();
    $this->getJson('/api/v1/schedules/calendar?from=2027-09-04&to=2027-09-05')
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('data.0.excused_count', 1);
});

it('cancels and restores upcoming sessions but never started ones', function () {
    $this->postJson('/api/v1/schedules', scheduleForm(['days' => [1, 6], 'user_ids' => [$this->student->id]]))->assertCreated();
    $sessions = $this->getJson('/api/v1/schedules/calendar?from=2027-03-22&to=2027-03-27')->json('data');

    $this->postJson("/api/v1/sessions/{$sessions[1]['id']}/cancel", ['reason' => 'Mentor travelling'])
        ->assertOk()
        ->assertJsonPath('data.status', 'cancelled')
        ->assertJsonPath('data.phase', 'cancelled')
        ->assertJsonPath('data.cancel_reason', 'Mentor travelling');

    // Regenerating (any schedule edit) does not undo the cancellation.
    $this->artisan('schedules:generate')->assertSuccessful();
    $this->getJson('/api/v1/schedules/calendar?from=2027-03-27&to=2027-03-27')->assertJsonPath('data.0.status', 'cancelled');

    $this->postJson("/api/v1/sessions/{$sessions[1]['id']}/restore")->assertOk()->assertJsonPath('data.status', 'scheduled');

    $this->postJson("/api/v1/sessions/{$sessions[0]['id']}/cancel")
        ->assertConflict()
        ->assertJsonPath('code', 'session_already_started');
});

it('creates one-off sessions for teams and resolves team members', function () {
    $team = app(TenantContext::class)->runAs($this->organization->id, fn () => Team::query()->create(['name' => 'Backend']));
    OrganizationMember::query()->where('user_id', $this->student->id)->update(['team_id' => $team->id]);

    $this->postJson('/api/v1/schedules', [
        'title' => 'Project review', 'kind' => 'one_off', 'starts_on' => '2027-03-31',
        'start_time' => '18:00', 'end_time' => '19:00', 'team_ids' => [$team->id], 'color' => 'amber',
    ])->assertCreated()->assertJsonPath('data.ends_on', '2027-03-31')->assertJsonPath('data.days', null);

    $this->getJson('/api/v1/schedules/calendar?from=2027-03-22&to=2027-04-30')
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.color', 'amber')
        ->assertJsonPath('data.0.members_count', 1);
});

it('filters the calendar by audience', function () {
    $this->postJson('/api/v1/schedules', scheduleForm(['title' => 'Office hours', 'user_ids' => [$this->mentor->id]]))->assertCreated();
    $this->postJson('/api/v1/schedules', scheduleForm(['title' => 'Cohort', 'user_ids' => [$this->student->id]]))->assertCreated();

    $range = 'from=2027-03-27&to=2027-03-27';
    $this->getJson("/api/v1/schedules/calendar?{$range}")->assertJsonCount(2, 'data');
    $this->getJson("/api/v1/schedules/calendar?{$range}&audience=mentors")->assertJsonCount(1, 'data')->assertJsonPath('data.0.title', 'Office hours');
    $this->getJson("/api/v1/schedules/calendar?{$range}&audience=students")->assertJsonCount(1, 'data')->assertJsonPath('data.0.title', 'Cohort');
});

it('validates the schedule form', function () {
    $outsider = memberOf(ownedOrganization()[0]);

    $this->postJson('/api/v1/schedules', scheduleForm())->assertJsonValidationErrors('user_ids');
    $this->postJson('/api/v1/schedules', scheduleForm(['end_time' => '08:00', 'user_ids' => [$this->student->id]]))->assertJsonValidationErrors('end_time');
    $this->postJson('/api/v1/schedules', scheduleForm(['break_minutes' => 240, 'user_ids' => [$this->student->id]]))->assertJsonValidationErrors('break_minutes');
    $this->postJson('/api/v1/schedules', scheduleForm(['days' => [7], 'user_ids' => [$this->student->id]]))->assertJsonValidationErrors('days.0');
    $this->postJson('/api/v1/schedules', scheduleForm(['days' => [], 'user_ids' => [$this->student->id]]))->assertJsonValidationErrors('days');
    $this->postJson('/api/v1/schedules', scheduleForm(['timezone' => 'Mars/Base', 'user_ids' => [$this->student->id]]))->assertJsonValidationErrors('timezone');
    $this->postJson('/api/v1/schedules', scheduleForm(['user_ids' => [$outsider->id]]))->assertJsonValidationErrors('user_ids.0');
    $this->postJson('/api/v1/schedules', scheduleForm(['user_ids' => ['not-a-uuid'], 'team_ids' => ['nope']]))->assertJsonValidationErrors(['user_ids.0', 'team_ids.0']);
    $this->getJson('/api/v1/schedules/calendar?from=2027-01-01&to=2027-06-01')->assertJsonValidationErrors('to');
    $this->getJson('/api/v1/schedules/not-a-uuid')->assertNotFound();
});

it('keeps schedules to managers and inside their organization', function () {
    $id = $this->postJson('/api/v1/schedules', scheduleForm(['user_ids' => [$this->student->id]]))->json('data.id');

    Sanctum::actingAs($this->student);
    $this->getJson('/api/v1/schedules')->assertForbidden();
    $this->getJson('/api/v1/schedules/calendar?from=2027-03-22&to=2027-03-28')->assertForbidden();
    $this->getJson('/api/v1/my/sessions?from=2027-03-22&to=2027-03-28')->assertOk()->assertJsonCount(2, 'data');

    // The mentor isn't in this schedule: their own calendar is empty.
    Sanctum::actingAs($this->mentor);
    $this->getJson('/api/v1/my/sessions?from=2027-03-22&to=2027-03-28')->assertOk()->assertJsonCount(0, 'data');

    [, $otherAdmin] = ownedOrganization();
    Sanctum::actingAs($otherAdmin);
    $this->getJson("/api/v1/schedules/{$id}")->assertNotFound();
    $this->getJson('/api/v1/schedules/calendar?from=2027-03-22&to=2027-03-28')->assertJsonCount(0, 'data');
});
