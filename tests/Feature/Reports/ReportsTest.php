<?php

use App\Models\User;
use App\Modules\Attendance\Models\AttendanceRecord;
use App\Modules\Audit\Models\AuditLog;
use App\Modules\Member\Models\Team;
use App\Modules\Organization\Enums\OrganizationRole;
use App\Modules\Organization\Models\Organization;
use App\Modules\Organization\Models\OrganizationMember;
use App\Modules\Reports\Mail\AttendanceReportMail;
use App\Modules\Reports\Models\ReportDelivery;
use App\Modules\Reports\Models\ReportSchedule;
use App\Shared\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;

/** A Cairo local time ("2027-03-20 18:05") in UTC. */
function inCairo(string $moment): CarbonImmutable
{
    return CarbonImmutable::parse($moment, 'Africa/Cairo')->utc();
}

/** Heartbeats every 30 s between two Cairo times, written straight to the table. */
function connectedBetween(Organization $organization, User $user, string $from, string $to): void
{
    $rows = [];
    for ($at = inCairo($from); $at <= inCairo($to); $at = $at->addSeconds(30)) {
        $rows[] = [
            'id' => (string) Str::uuid(), 'organization_id' => $organization->id, 'user_id' => $user->id, 'connection_id' => 'tab-1',
            'type' => $at->eq(inCairo($from)) ? 'joined' : 'heartbeat', 'source' => 'web', 'occurred_at' => $at, 'created_at' => $at,
        ];
    }
    foreach (array_chunk($rows, 200) as $chunk) {
        DB::table('attendance_events')->insert($chunk);
    }
}

/**
 * Week of Saturday 20 – Friday 26 March 2027, sessions Sat/Sun/Mon 18:00 – 22:00 Cairo for Omar (mentor),
 * Layla and Karim (students):
 *   Sat  Layla on time (18:05)        Karim late, 10 min counted (18:20)
 *   Sun  Layla on time                Karim absent
 *   Mon  Layla partial, left at 21:00 Karim excused (sick)
 * Omar never joins (absent).
 */
beforeEach(function () {
    $this->travelTo(inCairo('2027-03-20 10:00'));

    [$this->organization, $this->owner] = ownedOrganization(['name' => 'Acme']);
    $this->omar = memberOf($this->organization, OrganizationRole::Mentor, ['name' => 'Omar', 'phone' => '+201000000001']);
    $this->layla = memberOf($this->organization, OrganizationRole::Student, ['name' => 'Layla', 'phone' => '+201000000002']);
    $this->karim = memberOf($this->organization, OrganizationRole::Student, ['name' => 'Karim', 'phone' => '+201000000003']);

    $team = app(TenantContext::class)->runAs($this->organization->id, fn () => Team::query()->create(['name' => 'Frontend']));
    OrganizationMember::query()->withoutGlobalScopes()->whereIn('user_id', [$this->layla->id, $this->omar->id])->update(['team_id' => $team->id]);

    Sanctum::actingAs($this->owner);
    $this->postJson('/api/v1/schedules', [
        'title' => 'Frontend cohort', 'days' => [6, 0, 1], 'start_time' => '18:00', 'end_time' => '22:00',
        'user_ids' => [$this->omar->id, $this->layla->id, $this->karim->id],
    ])->assertCreated();
    $this->postJson('/api/v1/absences', ['user_id' => $this->karim->id, 'type' => 'sick', 'starts_on' => '2027-03-22', 'ends_on' => '2027-03-22'])->assertCreated();

    connectedBetween($this->organization, $this->layla, '2027-03-20 18:05', '2027-03-20 22:00');
    connectedBetween($this->organization, $this->karim, '2027-03-20 18:20', '2027-03-20 22:00');
    connectedBetween($this->organization, $this->layla, '2027-03-21 18:00', '2027-03-21 22:00');
    connectedBetween($this->organization, $this->layla, '2027-03-22 18:00', '2027-03-22 21:00');
});

function rowsByName(array $report): array
{
    return collect($report['members'])->keyBy('member.name')->all();
}

it('reports a week per member with rates, lateness, connected vs scheduled and left-early', function () {
    $this->travelTo(inCairo('2027-03-23 10:00'));

    $report = $this->getJson('/api/v1/reports/attendance?period=weekly&date=2027-03-23')
        ->assertOk()
        ->assertJsonPath('data.from', '2027-03-20')
        ->assertJsonPath('data.to', '2027-03-26')
        ->assertJsonCount(8, 'data.series')
        ->json('data');
    $rows = rowsByName($report);

    expect($rows['Layla'])->toMatchArray([
        'sessions_counted' => 3, 'sessions_attended' => 3, 'on_time' => 2, 'partial' => 1,
        'attendance_rate' => 100, 'punctuality_rate' => 66.7, 'left_early' => 1,
        'connected_minutes' => 655, 'scheduled_minutes' => 720,
    ])
        ->and($rows['Layla']['member'])->toMatchArray(['role' => 'student', 'team' => ['name' => 'Frontend', 'slug' => 'frontend']])
        ->and($rows['Karim'])->toMatchArray([
            'sessions_counted' => 2, 'sessions_attended' => 1, 'late' => 1, 'absent' => 1, 'excused' => 1,
            'attendance_rate' => 50, 'punctuality_rate' => 0, 'average_lateness_minutes' => 10,
            'connected_minutes' => 220, 'scheduled_minutes' => 480, // the excused session doesn't count
        ])
        ->and($rows['Omar'])->toMatchArray(['sessions_counted' => 3, 'sessions_attended' => 0, 'absent' => 3])
        ->and($report['totals'])->toMatchArray(['sessions_counted' => 8, 'sessions_attended' => 4, 'on_time' => 2, 'punctuality_rate' => 25]);

    expect(end($report['series']))->toMatchArray(['from' => '2027-03-20', 'connected_minutes' => 875, 'scheduled_minutes' => 1920, 'punctuality_rate' => 25])
        ->and($report['series'][0]['punctuality_rate'])->toBeNull();

    // Filters.
    expect(rowsByName($this->getJson('/api/v1/reports/attendance?period=weekly&date=2027-03-23&team=frontend')->json('data')))->toHaveKeys(['Layla', 'Omar'])->toHaveCount(2)
        ->and(rowsByName($this->getJson('/api/v1/reports/attendance?period=weekly&date=2027-03-23&role=student')->json('data')))->toHaveCount(2)
        ->and($this->getJson('/api/v1/reports/attendance?period=daily&date=2027-03-21')->json('data.totals.sessions_counted'))->toBe(3)
        ->and($this->getJson('/api/v1/reports/attendance?period=monthly&date=2027-03-23')->assertJsonCount(6, 'data.series')->json('data.from'))->toBe('2027-03-01');

    $this->getJson('/api/v1/reports/attendance?period=yearly')->assertUnprocessable()->assertJsonValidationErrors('period');
});

it('counts only finished sessions', function () {
    // Monday 21:00: Monday's session is still running.
    $this->travelTo(inCairo('2027-03-22 21:00'));

    expect($this->getJson('/api/v1/reports/attendance?period=daily&date=2027-03-22')->json('data.totals.sessions_counted'))->toBe(0)
        ->and($this->getJson('/api/v1/reports/attendance?period=weekly&date=2027-03-22')->json('data.totals.sessions_counted'))->toBe(6); // Saturday and Sunday
});

it("shows mentors their own sessions' students only, and keeps CSV and schedules for exporters", function () {
    $this->travelTo(inCairo('2027-03-23 10:00'));

    Sanctum::actingAs($this->omar);
    expect(array_keys(rowsByName($this->getJson('/api/v1/reports/attendance?period=weekly')->assertOk()->json('data'))))->toEqualCanonicalizing(['Layla', 'Karim']);
    $this->get('/api/v1/reports/attendance/export')->assertForbidden();
    $this->getJson('/api/v1/reports/schedules')->assertForbidden();

    $sara = memberOf($this->organization, OrganizationRole::Mentor, ['name' => 'Sara']);
    Sanctum::actingAs($sara);
    $this->getJson('/api/v1/reports/attendance?period=weekly')->assertOk()->assertJsonCount(0, 'data.members');

    Sanctum::actingAs($this->layla);
    $this->getJson('/api/v1/reports/attendance')->assertForbidden();
    $this->getJson('/api/v1/dashboard/overview')->assertForbidden();
});

it('exports the report as CSV, one line per member', function () {
    $this->travelTo(inCairo('2027-03-23 10:00'));

    $csv = $this->get('/api/v1/reports/attendance/export?period=weekly')->assertOk()->streamedContent();
    $lines = array_values(array_filter(explode("\n", $csv)));

    expect($lines[0])->toBe('member,role,team,from,to,sessions_attended,sessions_counted,attendance_rate,punctuality_rate,average_lateness_min,connected_min,scheduled_min,left_early,absent,excused')
        ->and($lines)->toHaveCount(4)
        ->and($lines[2])->toBe('Layla,student,Frontend,2027-03-20,2027-03-26,3,3,100,66.7,0,655,720,1,0,0');
});

it("gives admins today's overview: counts, live members, contacts, review list, trend and teams", function () {
    // Monday 19:00: Layla is connected right now, Karim is excused, Omar hasn't joined.
    $this->travelTo(inCairo('2027-03-22 19:00'));

    $overview = $this->getJson('/api/v1/dashboard/overview')->assertOk()->json('data');
    expect($overview)->toMatchArray(['date' => '2027-03-22', 'expected' => 2, 'present' => 1, 'present_now' => 1])
        ->and($overview['counts'])->toMatchArray(['on_time' => 1, 'scheduled' => 1, 'excused' => 1])
        ->and($overview['previous_counts'])->toMatchArray(['on_time' => 1, 'absent' => 2])
        ->and(collect($overview['live'])->pluck('name')->all())->toBe(['Layla'])
        ->and($overview['live'][0])->toMatchArray(['role' => 'student', 'team' => 'Frontend'])
        ->and($overview['punctuality'])->toHaveCount(14)
        ->and(end($overview['punctuality']))->toMatchArray(['date' => '2027-03-22', 'on_time' => 1])
        ->and($overview['punctuality'][12])->toMatchArray(['date' => '2027-03-21', 'on_time' => 1, 'absent' => 2])
        ->and($overview['week'])->toBe(['from' => '2027-03-20', 'to' => '2027-03-26'])
        ->and($overview['teams'][0])->toMatchArray(['team' => ['name' => 'Frontend', 'slug' => 'frontend'], 'punctuality_rate' => 50]); // Layla 2 on time, Omar 2 absent

    // Saturday: Karim was late; phones are shown to admins.
    $saturday = $this->getJson('/api/v1/dashboard/overview?date=2027-03-20')->assertOk()->json('data');
    expect($saturday['present_now'])->toBeNull()
        ->and($saturday['late'][0])->toMatchArray(['member' => ['id' => $this->karim->id, 'name' => 'Karim', 'phone' => '+201000000003'], 'counted_lateness_minutes' => 10])
        ->and(collect($saturday['absent'])->pluck('member.name')->all())->toBe(['Omar'])
        ->and(collect($saturday['needs_review'])->pluck('member.name')->all())->toBe(['Omar'])
        ->and($saturday['needs_review'][0])->toHaveKeys(['left_early_minutes', 'verification_ends_at']);

    // Team filter.
    $this->getJson('/api/v1/dashboard/overview?date=2027-03-20&team=frontend')->assertJsonPath('data.counts.late', 0);
});

it("gives a student their day: next session with its mentor, this month and what's left this week", function () {
    $this->travelTo(inCairo('2027-03-22 10:00'));
    Sanctum::actingAs($this->layla);

    $me = $this->getJson('/api/v1/dashboard/me')->assertOk()->json('data');
    expect($me['today'])->toBe('2027-03-22')
        ->and($me['next_session'])->toMatchArray(['date' => '2027-03-22', 'start_time' => '18:00', 'hosts' => ['Omar']])
        ->and($me['sessions_today'])->toHaveCount(1)
        ->and($me['sessions_left_this_week'])->toBe(1)
        ->and($me['month'])->toMatchArray(['sessions_counted' => 2, 'attendance_rate' => 100, 'punctuality_rate' => 100, 'minimum_attendance_percent' => 80])
        ->and($me['students'])->toBeNull();
});

it('gives a mentor their students today and who needs a follow-up', function () {
    $this->travelTo(inCairo('2027-03-22 19:00'));

    Sanctum::actingAs($this->omar);
    $this->artisan('attendance:recalculate');
    // A request on Saturday's record (pending review no longer counts); Sunday's absence still does: 0 %.
    $saturday = AttendanceRecord::query()->withoutGlobalScopes()->where('user_id', $this->karim->id)
        ->whereHas('session', fn ($query) => $query->withoutGlobalScopes()->where('local_date', '2027-03-20'))->sole();
    $this->postJson("/api/v1/attendance/records/{$saturday->id}/correction-requests", ['reason' => 'He was with me in the lab'])->assertCreated();

    $students = $this->getJson('/api/v1/dashboard/me')->assertOk()->json('data.students');
    expect($students)->toMatchArray(['expected' => 1, 'present_now' => 1, 'present' => 1, 'late_today' => 0])
        ->and(collect($students['follow_up'])->map(fn ($item) => $item['member']['name'].':'.$item['reason'])->all())
        ->toEqualCanonicalizing(['Karim:below_minimum', 'Karim:under_review']);
});

it('emails scheduled reports of the previous period and logs every delivery', function () {
    $this->travelTo(inCairo('2027-03-23 10:00'));
    Mail::fake();

    $this->postJson('/api/v1/reports/schedules', ['frequency' => 'weekly', 'recipients' => 'ops@acme.test, Mona@Acme.test'])
        ->assertCreated()
        ->assertJsonPath('data.recipients', ['ops@acme.test', 'mona@acme.test'])
        ->assertJsonPath('data.next_run_at', '2027-03-27T05:00:00Z'); // Saturday 07:00 Cairo
    $this->postJson('/api/v1/reports/schedules', ['frequency' => 'weekly', 'recipients' => ['not-an-email']])
        ->assertUnprocessable()->assertJsonValidationErrors('recipients.0');

    $this->travelTo(CarbonImmutable::parse('2027-03-27 05:05:00', 'UTC'));
    $this->artisan('reports:send')->assertSuccessful();

    Mail::assertSent(AttendanceReportMail::class, function (AttendanceReportMail $mail) {
        return $mail->hasTo('ops@acme.test') && $mail->hasTo('mona@acme.test')
            && $mail->report['from'] === '2027-03-20' && $mail->report['to'] === '2027-03-26'
            && $mail->report['totals']['sessions_counted'] === 8
            && str_contains($mail->csv, 'Layla,student,Frontend');
    });

    $schedule = ReportSchedule::query()->withoutGlobalScopes()->sole();
    expect($schedule->next_run_at->toIso8601ZuluString())->toBe('2027-04-03T05:00:00Z')
        ->and($schedule->last_sent_at)->not->toBeNull();

    // Nothing is due any more.
    $this->artisan('reports:send')->assertSuccessful();
    Mail::assertSentCount(1);

    $this->getJson('/api/v1/reports/schedules')
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('meta.deliveries.0.status', 'sent')
        ->assertJsonPath('meta.deliveries.0.from', '2027-03-20');

    $this->deleteJson("/api/v1/reports/schedules/{$schedule->id}")->assertOk();
    expect(AuditLog::query()->withoutGlobalScopes()->whereIn('action', ['report_schedule.created', 'report_schedule.deleted'])->count())->toBe(2)
        ->and(ReportDelivery::query()->withoutGlobalScopes()->count())->toBe(1); // the log stays
});

it('logs a failed delivery and moves on to the next run', function () {
    $this->travelTo(inCairo('2027-03-23 10:00'));
    $this->postJson('/api/v1/reports/schedules', ['frequency' => 'daily', 'recipients' => ['ops@acme.test']])->assertCreated();

    Mail::shouldReceive('to')->andThrow(new RuntimeException('SMTP is down'));
    $this->travelTo(CarbonImmutable::parse('2027-03-24 05:01:00', 'UTC'));
    $this->artisan('reports:send')->assertSuccessful();

    $delivery = ReportDelivery::query()->withoutGlobalScopes()->sole();
    expect($delivery->status)->toBe('failed')
        ->and($delivery->error)->toBe('SMTP is down')
        ->and($delivery->period_from->toDateString())->toBe('2027-03-23')
        ->and(ReportSchedule::query()->withoutGlobalScopes()->sole()->next_run_at->toIso8601ZuluString())->toBe('2027-03-25T05:00:00Z');
});

it('sends a schedule now without moving its next run', function () {
    $this->travelTo(inCairo('2027-03-27 10:00'));
    Mail::fake();
    $id = $this->postJson('/api/v1/reports/schedules', ['frequency' => 'weekly', 'recipients' => ['ops@acme.test']])->assertCreated()->json('data.id');

    $this->postJson("/api/v1/reports/schedules/{$id}/send")
        ->assertOk()
        ->assertJsonPath('data.status', 'sent')
        ->assertJsonPath('data.from', '2027-03-20')
        ->assertJsonPath('data.schedule_id', $id);

    Mail::assertSent(AttendanceReportMail::class, fn (AttendanceReportMail $mail) => $mail->hasTo('ops@acme.test') && $mail->report['to'] === '2027-03-26');
    $schedule = ReportSchedule::query()->withoutGlobalScopes()->sole();
    expect($schedule->next_run_at->toIso8601ZuluString())->toBe('2027-04-03T05:00:00Z')
        ->and($schedule->last_sent_at)->not->toBeNull()
        ->and(AuditLog::query()->withoutGlobalScopes()->where('action', 'report_schedule.sent_now')->count())->toBe(1);

    Sanctum::actingAs($this->omar); // mentors can't
    $this->postJson("/api/v1/reports/schedules/{$id}/send")->assertForbidden();
    Mail::assertSentCount(1);
});

it('says so when a report sent now fails, including a production server with no mailer', function () {
    $id = $this->postJson('/api/v1/reports/schedules', ['frequency' => 'daily', 'recipients' => ['ops@acme.test']])->assertCreated()->json('data.id');

    config(['mail.default' => 'brevo', 'services.brevo.key' => null]);
    $this->postJson("/api/v1/reports/schedules/{$id}/send")
        ->assertOk()->assertJsonPath('data.status', 'failed')->assertJsonPath('data.error', 'BREVO_API_KEY is not set.');

    config(['mail.default' => 'log']);
    app()->detectEnvironment(fn () => 'production');
    $this->postJson("/api/v1/reports/schedules/{$id}/send")
        ->assertOk()->assertJsonPath('data.status', 'failed')->assertJsonPath('data.error', 'Email is not set up on this server (MAIL_MAILER=log).');
    app()->detectEnvironment(fn () => 'testing');

    expect(ReportSchedule::query()->withoutGlobalScopes()->sole()->last_sent_at)->toBeNull();
});

it('builds the Brevo HTTPS mailer from its key', function () {
    config(['services.brevo.key' => 'test-key']);

    expect((string) Mail::mailer('brevo')->getSymfonyTransport())->toBe('brevo+api://api.brevo.com');
});
