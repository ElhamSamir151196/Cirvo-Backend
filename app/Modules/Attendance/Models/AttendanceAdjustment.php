<?php

namespace App\Modules\Attendance\Models;

use App\Models\User;
use App\Shared\Traits\BelongsToOrganization;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One manual correction with its reason and the values before / after.
 *
 * @property string $id
 * @property string $reason
 * @property array<string, mixed> $before
 * @property array<string, mixed> $after
 * @property Carbon $created_at
 * @property-read ?User $actor
 */
#[Fillable(['attendance_record_id', 'actor_id', 'reason', 'before', 'after'])]
class AttendanceAdjustment extends Model
{
    use BelongsToOrganization, HasUuids;

    public const UPDATED_AT = null;

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return ['before' => 'array', 'after' => 'array'];
    }

    /** @return BelongsTo<User, $this> */
    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }
}
