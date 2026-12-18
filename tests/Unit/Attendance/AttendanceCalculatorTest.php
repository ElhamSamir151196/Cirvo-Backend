<?php

use App\Modules\Attendance\DTOs\AttendanceResult;
use App\Modules\Attendance\DTOs\PresencePolicy;
use App\Modules\Attendance\DTOs\SessionWindow;
use App\Modules\Attendance\Enums\AttendanceStatus;
use App\Modules\Attendance\Enums\PresenceEventType;
use App\Modules\Attendance\Services\AttendanceCalculator;

// A 6:00 PM – 10:00 PM session (times as seconds from 6:00 PM), 10 minutes grace, 80 % minimum.
const SESSION_START = 18 * 3600;
const SESSION_END = 22 * 3600;

function clockAt(string $time): int
{
    [$hours, $minutes] = array_map('intval', explode(':', $time));

    return $hours * 3600 + $minutes * 60;
}

/** Joined at $from, heartbeat every 30 s until $to (inclusive), on one connection. */
function onlineBetween(string $from, string $to, string $connection = 'tab-1', bool $leave = false): array
{
    $events = [['connection' => $connection, 'type' => PresenceEventType::Joined, 'at' => clockAt($from)]];
    for ($second = clockAt($from) + 30; $second <= clockAt($to); $second += 30) {
        $events[] = ['connection' => $connection, 'type' => PresenceEventType::Heartbeat, 'at' => $second];
    }
    if ($leave) {
        $events[] = ['connection' => $connection, 'type' => PresenceEventType::Left, 'at' => clockAt($to)];
    }

    return $events;
}

function attendFor(array $events, array $session = [], ?int $now = null): AttendanceResult
{
    usort($events, fn ($a, $b) => $a['at'] <=> $b['at']);

    return (new AttendanceCalculator)->calculate($events, new SessionWindow(
        start: SESSION_START,
        end: SESSION_END,
        graceSeconds: $session['grace'] ?? 600,
        minimumPercent: $session['minimum'] ?? 80,
        allowedBreakSeconds: $session['breaks'] ?? 0,
        excused: $session['excused'] ?? false,
    ), new PresencePolicy(30), $now ?? SESSION_END + 3600);
}

it('counts a 6:07 PM arrival with 10 minutes grace as on time with zero counted lateness (SRS 13.1)', function () {
    $result = attendFor(onlineBetween('18:07', '22:00'));

    expect($result->status)->toBe(AttendanceStatus::OnTime)
        ->and($result->rawLateness)->toBe(7 * 60)
        ->and($result->countedLateness)->toBe(0);
});

it('counts a 6:15 PM arrival as late with five minutes counted lateness (SRS 13.1)', function () {
    $result = attendFor(onlineBetween('18:15', '22:00'));

    expect($result->status)->toBe(AttendanceStatus::Late)
        ->and($result->countedLateness)->toBe(5 * 60);
});

it('never marks anyone present from a schedule alone (SRS 13.1)', function () {
    expect(attendFor([])->status)->toBe(AttendanceStatus::Absent)
        ->and(attendFor([], now: clockAt('21:00'))->status)->toBe(AttendanceStatus::Scheduled)
        // Absent only after the verification window.
        ->and(attendFor([], now: SESSION_END + 600)->status)->toBe(AttendanceStatus::Scheduled)
        ->and(attendFor([], now: SESSION_END + 900)->status)->toBe(AttendanceStatus::Absent);
});

it('does not double count a disconnect / reconnect or two tabs (SRS 13.1, 5.4)', function () {
    // Dropped silently at 19:00, back at 19:20.
    $result = attendFor([...onlineBetween('17:55', '19:00'), ...onlineBetween('19:20', '22:00')]);
    expect($result->disconnects)->toBe(1)
        ->and($result->connected)->toBe(clockAt('19:00') - SESSION_START + clockAt('22:00') - clockAt('19:20'))
        ->and($result->firstJoin)->toBe(clockAt('17:55'))
        ->and($result->status)->toBe(AttendanceStatus::OnTime);

    // Two tabs open the whole time count once.
    $twoTabs = attendFor([...onlineBetween('18:00', '22:00', 'tab-1'), ...onlineBetween('18:00', '22:00', 'tab-2')]);
    expect($twoTabs->connected)->toBe(SESSION_END - SESSION_START)->and($twoTabs->disconnects)->toBe(0);

    // A second tab bridging the first tab's drop: no disconnect at all.
    $bridged = attendFor([...onlineBetween('18:00', '19:00', 'tab-1'), ...onlineBetween('18:50', '22:00', 'tab-2')]);
    expect($bridged->disconnects)->toBe(0)->and($bridged->connected)->toBe(SESSION_END - SESSION_START);
});

it('counts only confirmed time and treats an explicit leave as no disconnect', function () {
    $result = attendFor(onlineBetween('18:00', '20:00', leave: true));

    expect($result->connected)->toBe(2 * 3600)
        ->and($result->disconnects)->toBe(0)
        ->and($result->lastLeave)->toBe(clockAt('20:00'))
        // 2 h of 4 h is under 80 %: partial once final.
        ->and($result->status)->toBe(AttendanceStatus::Partial);

    // While the session runs the status isn't partial yet.
    expect(attendFor(onlineBetween('18:00', '20:00', leave: true), now: clockAt('20:30'))->status)->toBe(AttendanceStatus::OnTime);
});

it('reports breaks and idle time separately and credits allowed breaks', function () {
    $events = [
        ...onlineBetween('18:00', '22:00'),
        ['connection' => 'tab-1', 'type' => PresenceEventType::BreakStarted, 'at' => clockAt('19:00')],
        ['connection' => 'tab-1', 'type' => PresenceEventType::BreakEnded, 'at' => clockAt('20:00')],
        ['connection' => 'tab-1', 'type' => PresenceEventType::IdleStarted, 'at' => clockAt('21:00')],
        ['connection' => 'tab-1', 'type' => PresenceEventType::IdleEnded, 'at' => clockAt('21:30')],
    ];

    $noBreakAllowance = attendFor($events, ['minimum' => 80]);
    expect($noBreakAllowance->connected)->toBe(3 * 3600)
        ->and($noBreakAllowance->breaks)->toBe(3600)
        ->and($noBreakAllowance->idle)->toBe(1800) // reported, not subtracted
        ->and($noBreakAllowance->status)->toBe(AttendanceStatus::Partial); // 3 h of 4 h < 80 %

    expect(attendFor($events, ['minimum' => 80, 'breaks' => 3600])->status)->toBe(AttendanceStatus::OnTime);
});

it('ignores a drop-in that ended before the start and keeps excused members excused', function () {
    $result = attendFor([...onlineBetween('17:10', '17:20', leave: true), ...onlineBetween('18:30', '22:00')]);
    expect($result->firstJoin)->toBe(clockAt('18:30'))->and($result->status)->toBe(AttendanceStatus::Late);

    expect(attendFor(onlineBetween('18:00', '22:00'), ['excused' => true])->status)->toBe(AttendanceStatus::Excused);
});
