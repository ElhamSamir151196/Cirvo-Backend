<?php

use App\Models\User;
use App\Modules\Attendance\Models\AttendanceAdjustment;
use App\Modules\Attendance\Models\AttendanceEvent;
use App\Modules\Attendance\Models\AttendanceRecord;
use App\Modules\Audit\Models\AuditLog;
use App\Modules\Organization\Enums\OrganizationRole;
use App\Modules\Organization\Models\Organization;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;

// Saturday 27 March 2027, session 18:00 – 22:00 Cairo (UTC+2) = 16:00 – 20:00 UTC.
function cairo(string $time): CarbonImmutable
{
    return CarbonImmutable::parse("2027-03-27 {$time}", 'Africa/Cairo')->utc();
}

/** Signals sent through the API at the current (fake) time. */
function presence(User $user, string $type, string $connection = 'tab-1', array $extra = []): TestResponse
{
    Sanctum::actingAs($user);

    return test()->postJson('/api/v1/attendance/presence', ['type' => $type, 'connection_id' => $connection, ...$extra]);
}

/** Heartbeats every 30 s from $from to $to (Cairo times), written straight to the table for speed. */
function heartbeats(Organization $organization, User $user, string $from, string $to, string $connection = 'tab-1', bool $join = true): void
{
    $rows = [];
    for ($at = cairo($from); $at <= cairo($to); $at = $at->addSeconds(30)) {
        $rows[] = [
            'id' => (string) Str::uuid(), 'organization_id' => $organization->id, 'user_id' => $user->id,
            'connection_id' => $connection, 'type' => $join && $at->eq(cairo($from)) ? 'joined' : 'heartbeat',
            'source' => 'web', 'occurred_at' => $at, 'created_at' => $at,
        ];
    }
    foreach (array_chunk($rows, 200) as $chunk) {
        DB::table('attendance_events')->insert($chunk);
    }
}

function recordOf(User $user): AttendanceRecord
{
    return AttendanceRecord::query()->withoutGlobalScopes()->where('user_id', $user->id)->sole();
}

beforeEach(function () {
    $this->travelTo(cairo('17:00'));

    [$this->organization, $this->owner] = ownedOrganization(['name' => 'Acme']);
    $this->mentor = memberOf($this->organization, OrganizationRole::Mentor, ['name' => 'Omar']);
    $this->layla = memberOf($this->organization, OrganizationRole::Student, ['name' => 'Layla']);
    $this->karim = memberOf($this->organization, OrganizationRole::Student, ['name' => 'Karim']);
    $this->nour = memberOf($this->organization, OrganizationRole::Student, ['name' => 'Nour']);

    Sanctum::actingAs($this->owner);
    $this->postJson('/api/v1/schedules', [
        'title' => 'Frontend cohort', 'kind' => 'one_off', 'starts_on' => '2027-03-27',
        'start_time' => '18:00', 'end_time' => '22:00',
        'user_ids' => [$this->mentor->id, $this->layla->id, $this->karim->id, $this->nour->id],
    ])->assertCreated();
});

it('records presence with the server clock and stores retried signals once', function () {
    $eventId = (string) Str::uuid();

    presence($this->layla, 'joined', extra: ['event_id' => $eventId, 'client_time' => '2020-01-01T00:00:00Z', 'source' => 'mobile'])
        ->assertOk()
        ->assertJsonPath('data.received_at', cairo('17:00')->toIso8601ZuluString())
        ->assertJsonPath('data.heartbeat_interval_seconds', 30);
    presence($this->layla, 'joined', extra: ['event_id' => $eventId])->assertOk();

    $event = AttendanceEvent::query()->withoutGlobalScopes()->sole();
    expect($event->occurred_at->eq(cairo('17:00')))->toBeTrue()
        ->and($event->client_time->year)->toBe(2020) // kept for diagnostics only
        ->and($event->source->value)->toBe('mobile')
        ->and($event->organization_id)->toBe($this->organization->id);

    // Corrections can't be sent as presence.
    presence($this->layla, 'manual_adjustment')->assertUnprocessable()->assertJsonValidationErrors('type');
    presence($this->layla, 'heartbeat', 'bad id!')->assertUnprocessable()->assertJsonValidationErrors('connection_id');
});

it('applies grace and lateness exactly as the SRS acceptance criteria say', function () {
    heartbeats($this->organization, $this->layla, '18:07', '22:00'); // 7 min: within 10 min grace
    heartbeats($this->organization, $this->karim, '18:15', '22:00'); // 15 min: 5 min counted
    // Nour is scheduled but never joins: a schedule alone is never presence.

    $this->travelTo(cairo('19:00'));
    Sanctum::actingAs($this->owner);
    $this->getJson('/api/v1/attendance?date=2027-03-27')
        ->assertOk()
        ->assertJsonPath('meta.counts.on_time', 1)
        ->assertJsonPath('meta.counts.late', 1)
        ->assertJsonPath('meta.counts.scheduled', 2) // Nour and the mentor: not absent before the window ends
        ->assertJsonPath('meta.counts.absent', 0);

    expect(recordOf($this->layla)->counted_lateness_seconds)->toBe(0)
        ->and(recordOf($this->layla)->raw_lateness_seconds)->toBe(7 * 60)
        ->and(recordOf($this->karim)->counted_lateness_seconds)->toBe(5 * 60);

    // 22:10: the session ended but the 15-minute verification window hasn't.
    $this->travelTo(cairo('22:10'));
    $this->getJson('/api/v1/attendance?date=2027-03-27&status=scheduled')->assertJsonCount(2, 'data');

    $this->travelTo(cairo('22:16'));
    $rows = collect($this->getJson('/api/v1/attendance?date=2027-03-27&role=student')
        ->assertJsonPath('meta.counts.absent', 1)
        ->assertJsonCount(3, 'data')
        ->json('data'))->keyBy('member.name');

    expect($rows['Layla'])->toMatchArray(['status' => 'on_time', 'first_join' => '18:07', 'counted_lateness_minutes' => 0, 'final' => true])
        ->and($rows['Layla']['connected_minutes'])->toBe(233)
        ->and($rows['Karim'])->toMatchArray(['status' => 'late', 'counted_lateness_minutes' => 5])
        ->and($rows['Nour'])->toMatchArray(['status' => 'absent', 'first_join' => null, 'connected_minutes' => 0])
        ->and($rows['Nour']['member']['role'])->toBe('student')
        ->and($rows['Layla']['session'])->toMatchArray(['title' => 'Frontend cohort', 'start_time' => '18:00', 'grace_minutes' => 10]);
});

it('does not double count reconnects or two tabs, and flags repeated disconnects for review', function () {
    // Layla: two tabs the whole time, one of them reconnecting once.
    heartbeats($this->organization, $this->layla, '17:58', '22:00', 'tab-1');
    heartbeats($this->organization, $this->layla, '18:30', '19:00', 'tab-2');
    heartbeats($this->organization, $this->layla, '19:10', '22:00', 'tab-2');

    // Karim drops four times for 5 minutes.
    foreach ([['18:00', '18:30'], ['18:35', '19:00'], ['19:05', '20:00'], ['20:05', '21:00'], ['21:05', '22:00']] as [$from, $to]) {
        heartbeats($this->organization, $this->karim, $from, $to);
    }

    $this->travelTo(cairo('22:30'));
    $this->artisan('attendance:recalculate')->assertSuccessful();

    expect(recordOf($this->layla))->toMatchArray(['connected_seconds' => 4 * 3600, 'disconnects' => 0])
        ->and(recordOf($this->layla)->status->value)->toBe('on_time')
        ->and(recordOf($this->karim)->disconnects)->toBe(4)
        ->and(recordOf($this->karim)->connected_seconds)->toBe(4 * 3600 - 4 * 300)
        ->and(recordOf($this->karim)->status->value)->toBe('pending_review')
        ->and(recordOf($this->karim)->review_reason)->toBe('repeated_disconnects')
        ->and(recordOf($this->karim)->finalized_at)->not->toBeNull();
});

it('updates the record right away when a member joins or leaves through the API', function () {
    $this->travelTo(cairo('18:20'));
    presence($this->layla, 'joined')->assertOk();

    expect(recordOf($this->layla))->toMatchArray(['counted_lateness_seconds' => 10 * 60])
        ->and(recordOf($this->layla)->status->value)->toBe('late');
});

it('requires a reason for corrections, keeps them through recalculation and audits them', function () {
    heartbeats($this->organization, $this->karim, '18:25', '22:00');
    $this->travelTo(cairo('22:30'));
    $this->artisan('attendance:recalculate')->assertSuccessful();
    $record = recordOf($this->karim);
    expect($record->status->value)->toBe('late');

    Sanctum::actingAs($this->owner);
    $this->postJson("/api/v1/attendance/records/{$record->id}/adjust", ['first_join' => '18:05'])
        ->assertUnprocessable()->assertJsonValidationErrors('reason');
    $this->postJson("/api/v1/attendance/records/{$record->id}/adjust", ['reason' => 'Network outage'])
        ->assertUnprocessable()->assertJsonValidationErrors('status');
    $this->postJson("/api/v1/attendance/records/{$record->id}/adjust", ['status' => 'pending_review', 'reason' => 'Network outage'])
        ->assertUnprocessable();

    $this->postJson("/api/v1/attendance/records/{$record->id}/adjust", ['first_join' => '18:05', 'reason' => 'Building network outage, confirmed by IT'])
        ->assertOk()
        ->assertJsonPath('data.status', 'on_time')
        ->assertJsonPath('data.first_join', '18:05')
        ->assertJsonPath('data.counted_lateness_minutes', 0)
        ->assertJsonPath('data.adjusted', true)
        ->assertJsonPath('data.adjustments.0.reason', 'Building network outage, confirmed by IT')
        ->assertJsonPath('data.adjustments.0.before.status', 'late')
        ->assertJsonPath('data.adjustments.0.after.status', 'on_time');

    // A later recalculation keeps the correction.
    $this->artisan('attendance:recalculate')->assertSuccessful();
    expect(recordOf($this->karim)->status->value)->toBe('on_time');

    $log = AuditLog::query()->withoutGlobalScopes()->where('action', 'attendance.adjusted')->sole();
    expect($log->reason)->toBe('Building network outage, confirmed by IT')
        ->and($log->actor_id)->toBe($this->owner->id)
        ->and($log->before['status'])->toBe('late')
        ->and($log->after['first_join'])->toBe('18:05');
    expect(AttendanceAdjustment::query()->withoutGlobalScopes()->count())->toBe(1)
        ->and(AttendanceEvent::query()->withoutGlobalScopes()->where('type', 'manual_adjustment')->count())->toBe(1);

    // Mentors and students can't correct.
    Sanctum::actingAs($this->mentor);
    $this->postJson("/api/v1/attendance/records/{$record->id}/adjust", ['status' => 'absent', 'reason' => 'Trying it'])->assertForbidden();
    $this->getJson('/api/v1/attendance')->assertForbidden();
});

it('lets a mentor request an edit that an admin approves or rejects', function () {
    heartbeats($this->organization, $this->karim, '18:25', '22:00');
    $this->travelTo(cairo('22:30'));
    $this->artisan('attendance:recalculate')->assertSuccessful();
    $karim = recordOf($this->karim);
    $nour = recordOf($this->nour);

    Sanctum::actingAs($this->mentor);
    $this->getJson('/api/v1/attendance/students?date=2027-03-27')
        ->assertOk()
        ->assertJsonCount(3, 'data') // students only, not the mentor
        ->assertJsonPath('meta.counts.expected', 3)
        ->assertJsonPath('meta.counts.present', 1)
        ->assertJsonPath('meta.counts.late', 1)
        ->assertJsonPath('meta.counts.absent', 2)
        ->assertJsonPath('meta.counts.average_connected_minutes', 215);

    $this->postJson("/api/v1/attendance/records/{$karim->id}/correction-requests", ['status' => 'on_time'])
        ->assertUnprocessable()->assertJsonValidationErrors('reason');
    $this->postJson("/api/v1/attendance/records/{$karim->id}/correction-requests", ['status' => 'on_time', 'reason' => 'He was in the lab with me'])
        ->assertCreated()
        ->assertJsonPath('data.status', 'pending_review')
        ->assertJsonPath('data.review_reason', 'correction_requested')
        ->assertJsonPath('data.pending_request.requested_by', 'Omar');
    $this->postJson("/api/v1/attendance/records/{$karim->id}/correction-requests", ['reason' => 'Once more please'])
        ->assertConflict()->assertJsonPath('code', 'correction_already_pending');
    // Not a student's record: hidden.
    $this->postJson('/api/v1/attendance/records/'.recordOf($this->mentor)->id.'/correction-requests', ['reason' => 'Fix mine'])->assertNotFound();
    $this->postJson("/api/v1/attendance/records/{$nour->id}/correction-requests", ['status' => 'excused', 'reason' => 'She was sick today'])->assertCreated();

    Sanctum::actingAs($this->owner);
    $requests = $this->getJson('/api/v1/attendance/correction-requests')->assertOk()->assertJsonCount(2, 'data')->json('data');
    expect($requests[0]['record']['member']['name'])->toBe('Karim');

    $this->postJson("/api/v1/attendance/correction-requests/{$requests[0]['id']}/approve")
        ->assertOk()->assertJsonPath('data.status', 'on_time')->assertJsonPath('data.adjusted', true);
    $this->postJson("/api/v1/attendance/correction-requests/{$requests[0]['id']}/approve")
        ->assertConflict()->assertJsonPath('code', 'correction_not_pending');
    $this->postJson("/api/v1/attendance/correction-requests/{$requests[1]['id']}/reject", ['reason' => 'No sick note received'])
        ->assertOk()->assertJsonPath('data.status', 'absent');

    expect(AuditLog::query()->withoutGlobalScopes()->whereIn('action', ['attendance.correction_requested', 'attendance.correction_approved', 'attendance.correction_rejected', 'attendance.adjusted'])->pluck('action')->countBy()->all())
        ->toEqual(['attendance.correction_requested' => 2, 'attendance.correction_approved' => 1, 'attendance.correction_rejected' => 1, 'attendance.adjusted' => 1]);
    $this->getJson('/api/v1/attendance/correction-requests')->assertJsonCount(0, 'data');
});

it('hides other sessions from mentors who are not part of them', function () {
    $other = memberOf($this->organization, OrganizationRole::Mentor, ['name' => 'Sara']);
    $this->travelTo(cairo('22:30'));

    Sanctum::actingAs($other);
    $this->getJson('/api/v1/attendance/students?date=2027-03-27')->assertOk()->assertJsonCount(0, 'data');
    $this->artisan('attendance:recalculate');
    $this->postJson('/api/v1/attendance/records/'.recordOf($this->nour)->id.'/correction-requests', ['reason' => 'Not my student'])->assertNotFound();

    Sanctum::actingAs($this->layla);
    $this->getJson('/api/v1/attendance/students')->assertForbidden();
});

it('shows a member their month: summary, calendar days and sessions', function () {
    heartbeats($this->organization, $this->karim, '18:15', '22:00');
    $this->travelTo(cairo('22:30'));

    Sanctum::actingAs($this->karim);
    $this->getJson('/api/v1/my/attendance?month=2027-03')
        ->assertOk()
        ->assertJsonPath('data.month', '2027-03')
        ->assertJsonPath('data.summary.sessions_counted', 1)
        ->assertJsonPath('data.summary.sessions_attended', 1)
        ->assertJsonPath('data.summary.punctuality_rate', 0)
        ->assertJsonPath('data.summary.average_lateness_minutes', 5)
        ->assertJsonPath('data.summary.connected_minutes', 225)
        ->assertJsonPath('data.days.0', ['date' => '2027-03-27', 'status' => 'late'])
        ->assertJsonPath('data.sessions.0.counted_lateness_minutes', 5)
        ->assertJsonPath('meta.previous.sessions_counted', 0);

    // Future sessions are not part of "my attendance".
    $this->getJson('/api/v1/my/attendance?month=2027-04')->assertJsonCount(0, 'data.sessions');
    $this->getJson('/api/v1/my/attendance?month=March')->assertUnprocessable();
});

it('shows a month with several sessions', function () {
    $this->postJson('/api/v1/schedules', [
        'title' => 'Stand-up', 'kind' => 'one_off', 'starts_on' => '2027-03-27',
        'start_time' => '17:30', 'end_time' => '17:45', 'user_ids' => [$this->karim->id],
    ])->assertCreated();
    $this->travelTo(cairo('22:30'));

    Sanctum::actingAs($this->karim);
    $this->getJson('/api/v1/my/attendance?month=2027-03')
        ->assertOk()
        ->assertJsonCount(2, 'data.sessions')
        ->assertJsonPath('data.sessions.0.session.title', 'Frontend cohort')
        ->assertJsonPath('data.sessions.1.member.name', 'Karim');
});

it('marks members excused by an absence as excused', function () {
    Sanctum::actingAs($this->owner);
    $this->postJson('/api/v1/absences', ['user_id' => $this->nour->id, 'type' => 'sick', 'starts_on' => '2027-03-27', 'ends_on' => '2027-03-27', 'reason' => 'Flu'])->assertCreated();

    $this->travelTo(cairo('22:30'));
    $this->getJson('/api/v1/attendance?date=2027-03-27')->assertJsonPath('meta.counts.excused', 1)->assertJsonPath('meta.counts.absent', 3);
    expect(recordOf($this->nour)->status->value)->toBe('excused');
});

it('exports the day as CSV for members allowed to export', function () {
    heartbeats($this->organization, $this->layla, '18:07', '22:00');
    $this->travelTo(cairo('22:30'));

    Sanctum::actingAs($this->owner);
    $csv = $this->get('/api/v1/attendance/export?date=2027-03-27&role=student')->assertOk()->streamedContent();
    $lines = array_values(array_filter(explode("\n", $csv)));

    expect($lines[0])->toBe('member,role,team,session,date,scheduled_start,first_join,counted_lateness_min,connected_min,break_min,idle_min,disconnects,status,adjusted')
        ->and($lines)->toHaveCount(4)
        ->and(collect($lines)->first(fn ($line) => str_starts_with($line, 'Layla')))->toBe('Layla,student,,"Frontend cohort",2027-03-27,18:00,18:07,0,233,0,0,0,on_time,no');

    Sanctum::actingAs($this->mentor);
    $this->get('/api/v1/attendance/export')->assertForbidden();
});

it('keeps attendance inside the organization', function () {
    $this->travelTo(cairo('22:30'));
    $this->artisan('attendance:recalculate');
    $record = recordOf($this->layla);

    [, $stranger] = ownedOrganization(['name' => 'Other']);
    Sanctum::actingAs($stranger);
    $this->getJson("/api/v1/attendance/records/{$record->id}")->assertNotFound();
    $this->postJson("/api/v1/attendance/records/{$record->id}/adjust", ['status' => 'absent', 'reason' => 'Not mine'])->assertNotFound();
    $this->getJson('/api/v1/attendance?date=2027-03-27')->assertOk()->assertJsonCount(0, 'data');
});

it('re-evaluates partial attendance when connected time is corrected', function () {
    heartbeats($this->organization, $this->layla, '18:00', '19:00'); // 1 h of 4 h: partial
    $this->travelTo(cairo('22:30'));
    $this->artisan('attendance:recalculate');
    $record = recordOf($this->layla);
    expect($record->status->value)->toBe('partial');

    Sanctum::actingAs($this->owner);
    $this->postJson("/api/v1/attendance/records/{$record->id}/adjust", ['connected_minutes' => 230, 'reason' => 'Worked offline in the lab, confirmed'])
        ->assertOk()
        ->assertJsonPath('data.connected_minutes', 230)
        ->assertJsonPath('data.status', 'on_time');
});

it('keeps one record when two pages calculate a new session at the same moment', function () {
    heartbeats($this->organization, $this->layla, '18:00', '19:00');
    $this->travelTo(cairo('19:00'));

    // The other page saves Layla's record right after this one looked for existing records.
    $raced = false;
    DB::listen(function ($query) use (&$raced): void {
        if ($raced || ! str_starts_with($query->sql, 'select * from "attendance_records"')) {
            return;
        }
        $raced = true;
        DB::table('attendance_records')->insert([
            'id' => (string) Str::uuid(), 'organization_id' => $this->organization->id, 'user_id' => $this->layla->id,
            'scheduled_session_id' => DB::table('scheduled_sessions')->value('id'), 'status' => 'scheduled',
            'created_at' => now(), 'updated_at' => now(),
        ]);
    });

    Sanctum::actingAs($this->layla);
    $this->getJson('/api/v1/dashboard/me')->assertOk();

    expect($raced)->toBeTrue()
        ->and(recordOf($this->layla)->status->value)->toBe('on_time')
        ->and(AttendanceRecord::query()->withoutGlobalScopes()->count())->toBe(4);
});
