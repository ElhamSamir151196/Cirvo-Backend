<?php

namespace App\Modules\Audit\Models;

use App\Models\User;
use App\Modules\Audit\Enums\AuditAction;
use App\Modules\Organization\Models\Organization;
use App\Shared\Traits\BelongsToOrganization;
use App\Shared\Traits\Filterable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * One audit entry. Append-only: the model refuses updates and deletes.
 *
 * @property string $id
 * @property AuditAction $action
 * @property ?string $actor_name
 * @property ?string $subject_label
 * @property ?array<string, mixed> $before
 * @property ?array<string, mixed> $after
 * @property ?string $reason
 * @property Carbon $created_at
 */
#[Fillable(['organization_id', 'actor_id', 'actor_name', 'action', 'subject_type', 'subject_id', 'subject_label', 'before', 'after', 'reason', 'ip_address'])]
class AuditLog extends Model
{
    use BelongsToOrganization, Filterable, HasUuids;

    public const UPDATED_AT = null;

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Audit log entries are append-only.'));
        static::deleting(fn () => throw new LogicException('Audit log entries are append-only.'));
    }

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return [
            'action' => AuditAction::class,
            'before' => 'array',
            'after' => 'array',
            'created_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }

    /** @return BelongsTo<Organization, $this> */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class)->withTrashed();
    }
}
