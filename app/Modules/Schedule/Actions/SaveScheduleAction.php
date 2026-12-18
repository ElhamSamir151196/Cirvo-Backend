<?php

namespace App\Modules\Schedule\Actions;

use App\Models\User;
use App\Modules\Audit\Enums\AuditAction;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Schedule\DTOs\ScheduleData;
use App\Modules\Schedule\Models\Schedule;
use App\Modules\Schedule\Services\SessionGenerator;
use Illuminate\Support\Facades\DB;

/**
 * Creates or edits a schedule, then regenerates its sessions that haven't started.
 * Who changed it and what changed goes to the audit log (SRS §5.1: "record who changed a schedule and when").
 */
final class SaveScheduleAction
{
    private const AUDITED = ['title', 'room_id', 'timezone', 'days', 'start_time', 'end_time', 'starts_on', 'ends_on', 'grace_minutes', 'minimum_attendance_percent', 'break_minutes'];

    public function __construct(
        private readonly SessionGenerator $generator,
        private readonly AuditLogger $audit,
    ) {}

    public function create(ScheduleData $data, User $actor): Schedule
    {
        return DB::transaction(function () use ($data, $actor): Schedule {
            $schedule = new Schedule($data->attributes());
            $schedule->forceFill(['created_by' => $actor->id, 'updated_by' => $actor->id])->save();
            $schedule->syncParticipants($data->userIds, $data->teamIds);

            $this->generator->sync($schedule);
            $this->audit->record(AuditAction::ScheduleCreated, $schedule, $schedule->title, after: $this->snapshot($schedule), actor: $actor);

            return $schedule;
        });
    }

    public function update(Schedule $schedule, ScheduleData $data, User $actor): Schedule
    {
        return DB::transaction(function () use ($schedule, $data, $actor): Schedule {
            $before = $this->snapshot($schedule);

            $schedule->fill($data->attributes())->forceFill(['updated_by' => $actor->id])->save();
            $schedule->syncParticipants($data->userIds, $data->teamIds);
            $this->generator->sync($schedule);

            $after = $this->snapshot($schedule->refresh());
            $changed = array_keys(array_filter($after, fn ($value, $key) => ($before[$key] ?? null) !== $value, ARRAY_FILTER_USE_BOTH));

            if ($changed !== []) {
                $this->audit->record(
                    AuditAction::ScheduleUpdated, $schedule, $schedule->title,
                    array_intersect_key($before, array_flip($changed)), array_intersect_key($after, array_flip($changed)), actor: $actor,
                );
            }

            return $schedule;
        });
    }

    /** Deletes the rule and its sessions that haven't started; past sessions stay for reports. */
    public function delete(Schedule $schedule, User $actor): void
    {
        DB::transaction(function () use ($schedule, $actor): void {
            $schedule->delete();
            $this->generator->sync($schedule);
            $this->audit->record(AuditAction::ScheduleDeleted, $schedule, $schedule->title, actor: $actor);
        });
    }

    /**
     * Comparable values for the audit diff.
     *
     * @return array<string, mixed>
     */
    private function snapshot(Schedule $schedule): array
    {
        $participants = $schedule->participantIds();
        sort($participants['users']);
        sort($participants['teams']);

        $values = [];
        foreach (self::AUDITED as $key) {
            $value = $schedule->getAttribute($key);
            $values[$key] = match ($key) {
                'start_time' => $schedule->startTime(),
                'end_time' => $schedule->endTime(),
                'starts_on', 'ends_on' => $value?->toDateString(),
                'days' => $value === null ? null : array_map('intval', $value),
                default => $value,
            };
        }

        return [...$values, 'members' => count($participants['users']), 'teams' => count($participants['teams'])];
    }
}
