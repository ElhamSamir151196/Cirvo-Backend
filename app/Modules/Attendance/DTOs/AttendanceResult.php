<?php

namespace App\Modules\Attendance\DTOs;

use App\Modules\Attendance\Enums\AttendanceStatus;

/** The calculated attendance of one member at one session (all times UNIX seconds). */
final readonly class AttendanceResult
{
    public function __construct(
        public ?int $firstJoin,
        public ?int $lastLeave,
        public int $rawLateness,
        public int $countedLateness,
        public int $connected,
        public int $breaks,
        public int $idle,
        public int $disconnects,
        public AttendanceStatus $status,
        public bool $finalized,
    ) {}
}
