<?php

namespace App\Modules\Schedule\Models;

use App\Models\User;
use App\Modules\Schedule\Enums\AbsenceType;
use App\Shared\Casts\LocalDate;
use App\Shared\Traits\BelongsToOrganization;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Approved leave / absence of one member: their sessions from starts_on to ends_on are excused.
 *
 * @property string $id
 * @property string $user_id
 * @property AbsenceType $type
 * @property CarbonImmutable $starts_on
 * @property CarbonImmutable $ends_on
 * @property ?string $reason
 * @property-read User $user
 */
#[Fillable(['user_id', 'type', 'starts_on', 'ends_on', 'reason'])]
class Absence extends Model
{
    use BelongsToOrganization, HasUuids;

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return ['type' => AbsenceType::class, 'starts_on' => LocalDate::class, 'ends_on' => LocalDate::class];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<User, $this> */
    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }
}
