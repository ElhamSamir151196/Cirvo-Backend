<?php

namespace App\Modules\SuperAdmin\Models;

use App\Models\User;
use App\Modules\Organization\Models\Organization;
use App\Modules\SuperAdmin\Enums\PlatformAuditAction;
use App\Shared\Traits\Filterable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * One action taken by a platform super admin. Append-only, like AuditLog.
 * Not tenant-scoped: only super admins read it.
 *
 * @property string $id
 * @property ?string $actor_id
 * @property ?string $actor_name
 * @property PlatformAuditAction $action
 * @property ?string $organization_id
 * @property ?string $target_user_id
 * @property ?string $subject_label
 * @property ?string $reason
 * @property Carbon $created_at
 */
#[Fillable(['actor_id', 'actor_name', 'action', 'organization_id', 'target_user_id', 'subject_label', 'reason', 'ip_address'])]
class PlatformAuditLog extends Model
{
    use Filterable, HasUuids;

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
            'action' => PlatformAuditAction::class,
            'created_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Organization, $this> */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class)->withTrashed();
    }

    /** @return BelongsTo<User, $this> */
    public function targetUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'target_user_id');
    }
}
