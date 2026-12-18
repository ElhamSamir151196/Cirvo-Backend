<?php

namespace App\Modules\Attendance\DTOs;

/** What the calculator needs to know about one scheduled session, as UNIX seconds. */
final readonly class SessionWindow
{
    public function __construct(
        public int $start,
        public int $end,
        public int $graceSeconds,
        public int $minimumPercent,
        public int $allowedBreakSeconds,
        public bool $excused,
    ) {}

    public function duration(): int
    {
        return max(1, $this->end - $this->start);
    }
}
