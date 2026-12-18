<?php

namespace App\Modules\Schedule\Actions;

use App\Models\User;
use App\Modules\Audit\Enums\AuditAction;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Schedule\Enums\AbsenceType;
use App\Modules\Schedule\Models\Absence;
use App\Modules\Schedule\Models\Holiday;
use App\Modules\Schedule\Services\SessionGenerator;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Holidays (no sessions that day) and approved absences / leave (a member's sessions become excused).
 * Both are audited; sessions that already started are never removed by a new holiday.
 */
final class ManageCalendarAction
{
    public function __construct(
        private readonly SessionGenerator $generator,
        private readonly AuditLogger $audit,
    ) {}

    public function addHoliday(string $date, string $name, User $actor): Holiday
    {
        return DB::transaction(function () use ($date, $name, $actor): Holiday {
            $holiday = new Holiday(['date' => $date, 'name' => $name]);
            $holiday->forceFill(['created_by' => $actor->id])->save();

            $this->generator->syncAll($this->horizon($date));
            $this->audit->record(AuditAction::HolidayAdded, $holiday, $name, after: ['date' => $date], actor: $actor);

            return $holiday;
        });
    }

    public function removeHoliday(Holiday $holiday, User $actor): void
    {
        DB::transaction(function () use ($holiday, $actor): void {
            $holiday->delete();
            $this->generator->syncAll($this->horizon($holiday->date->toDateString()));
            $this->audit->record(AuditAction::HolidayRemoved, $holiday, $holiday->name, before: ['date' => $holiday->date->toDateString()], actor: $actor);
        });
    }

    public function addAbsence(string $userId, AbsenceType $type, string $startsOn, string $endsOn, ?string $reason, User $actor): Absence
    {
        return DB::transaction(function () use ($userId, $type, $startsOn, $endsOn, $reason, $actor): Absence {
            $absence = new Absence(['user_id' => $userId, 'type' => $type, 'starts_on' => $startsOn, 'ends_on' => $endsOn, 'reason' => $reason]);
            $absence->forceFill(['approved_by' => $actor->id])->save();

            $this->generator->applyAbsence($absence);
            $this->audit->record(AuditAction::AbsenceAdded, $absence, $absence->user->name, after: [
                'type' => $type->value, 'from' => $startsOn, 'to' => $endsOn,
            ], reason: $reason, actor: $actor);

            return $absence;
        });
    }

    public function removeAbsence(Absence $absence, User $actor): void
    {
        DB::transaction(function () use ($absence, $actor): void {
            $this->generator->applyAbsence($absence, remove: true);
            $absence->delete();
            $this->audit->record(AuditAction::AbsenceRemoved, $absence, $absence->user->name, before: [
                'type' => $absence->type->value, 'from' => $absence->starts_on->toDateString(), 'to' => $absence->ends_on->toDateString(),
            ], actor: $actor);
        });
    }

    /** Make sure the regeneration reaches a holiday that is further away than the usual window. */
    private function horizon(string $date): CarbonImmutable
    {
        $window = CarbonImmutable::today()->addDays(SessionGenerator::WINDOW_DAYS);
        $day = CarbonImmutable::parse($date);

        return $day->greaterThan($window) ? $day : $window;
    }
}
