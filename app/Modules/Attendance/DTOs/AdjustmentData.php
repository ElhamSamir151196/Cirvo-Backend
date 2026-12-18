<?php

namespace App\Modules\Attendance\DTOs;

use App\Modules\Attendance\Enums\AttendanceStatus;

/**
 * A manual correction. Only the given fields change; `firstJoinAt` = false leaves the first join alone,
 * null clears it ("never joined").
 */
final readonly class AdjustmentData
{
    public function __construct(
        public string $reason,
        public ?AttendanceStatus $status = null,
        public int|false|null $firstJoinAt = false,
        public ?int $connectedSeconds = null,
    ) {}
}
