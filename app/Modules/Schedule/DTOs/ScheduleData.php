<?php

namespace App\Modules\Schedule\DTOs;

use App\Modules\Schedule\Enums\ScheduleColor;
use App\Modules\Schedule\Enums\ScheduleKind;
use App\Shared\DTOs\DataTransferObject;

/** A validated schedule form (create or full update). */
final readonly class ScheduleData extends DataTransferObject
{
    /**
     * @param  ?array<int, int>  $days
     * @param  array<int, string>  $userIds
     * @param  array<int, string>  $teamIds
     */
    public function __construct(
        public string $title,
        public ScheduleColor $color,
        public ScheduleKind $kind,
        public ?string $roomId,
        public string $timezone,
        public ?array $days,
        public string $startTime,
        public string $endTime,
        public string $startsOn,
        public ?string $endsOn,
        public int $graceMinutes,
        public int $minimumAttendancePercent,
        public int $breakMinutes,
        public array $userIds,
        public array $teamIds,
    ) {}

    /**
     * Columns of the schedules table.
     *
     * @return array<string, mixed>
     */
    public function attributes(): array
    {
        return [
            'title' => $this->title,
            'color' => $this->color,
            'kind' => $this->kind,
            'room_id' => $this->roomId,
            'timezone' => $this->timezone,
            'days' => $this->kind === ScheduleKind::Recurring ? $this->days : null,
            'start_time' => $this->startTime,
            'end_time' => $this->endTime,
            'starts_on' => $this->startsOn,
            'ends_on' => $this->kind === ScheduleKind::OneOff ? $this->startsOn : $this->endsOn,
            'grace_minutes' => $this->graceMinutes,
            'minimum_attendance_percent' => $this->minimumAttendancePercent,
            'break_minutes' => $this->breakMinutes,
        ];
    }
}
