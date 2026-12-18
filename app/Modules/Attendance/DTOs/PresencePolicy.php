<?php

namespace App\Modules\Attendance\DTOs;

/**
 * The heartbeat policy (SRS §5.4), from the organization's attendance settings.
 *
 *  - A connection is alive while signals keep coming at most `tolerance()` seconds apart
 *    (two heartbeat intervals + 10 s for network jitter). A longer gap is a disconnect.
 *  - Connected time counts only up to the LAST signal ("confirmed"), never past it.
 */
final readonly class PresencePolicy
{
    /** A join up to this long before the start counts as arriving on time. */
    public const EARLY_JOIN_SECONDS = 3600;

    /** "Absent" is final only this long after the session ends (SRS §5.3 verification window). */
    public const VERIFICATION_SECONDS = 900;

    /** This many drops in one session asks for a human review. */
    public const REVIEW_DISCONNECTS = 4;

    public function __construct(
        public int $heartbeatSeconds = 30,
        public bool $trackIdle = true,
        public bool $allowBreaks = true,
    ) {}

    public function tolerance(): int
    {
        return 2 * $this->heartbeatSeconds + 10;
    }
}
