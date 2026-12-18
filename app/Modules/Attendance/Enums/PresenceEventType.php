<?php

namespace App\Modules\Attendance\Enums;

/**
 * Presence signals (SRS §5.2). "Disconnected" and "Reconnected" are not sent: the server derives them
 * from missing heartbeats, so a client can't hide a drop. `manual_adjustment` is written by corrections.
 */
enum PresenceEventType: string
{
    case Joined = 'joined';
    case Heartbeat = 'heartbeat';
    case Left = 'left';
    case BreakStarted = 'break_started';
    case BreakEnded = 'break_ended';
    case IdleStarted = 'idle_started';
    case IdleEnded = 'idle_ended';
    case ManualAdjustment = 'manual_adjustment';

    /** Types a client may send. */
    public static function fromClients(): array
    {
        return array_values(array_filter(self::cases(), fn (self $type) => $type !== self::ManualAdjustment));
    }

    /** Signals that prove the connection is alive. */
    public function isSignal(): bool
    {
        return $this !== self::ManualAdjustment;
    }
}
