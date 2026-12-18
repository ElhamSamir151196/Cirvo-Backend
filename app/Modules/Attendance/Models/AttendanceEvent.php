<?php

namespace App\Modules\Attendance\Models;

use App\Modules\Attendance\Enums\EventSource;
use App\Modules\Attendance\Enums\PresenceEventType;
use App\Shared\Traits\BelongsToOrganization;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One presence signal. `occurred_at` is the server's clock (SRS: client timestamps are never the source of truth).
 *
 * @property string $id
 * @property string $user_id
 * @property string $connection_id
 * @property PresenceEventType $type
 * @property EventSource $source
 * @property Carbon $occurred_at
 * @property ?Carbon $client_time
 * @property ?array<string, mixed> $metadata
 */
#[Fillable(['user_id', 'connection_id', 'type', 'source', 'occurred_at', 'client_time', 'client_event_id', 'metadata'])]
class AttendanceEvent extends Model
{
    use BelongsToOrganization, HasUuids;

    public const UPDATED_AT = null;

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return [
            'type' => PresenceEventType::class,
            'source' => EventSource::class,
            'occurred_at' => 'datetime',
            'client_time' => 'datetime',
            'metadata' => 'array',
        ];
    }
}
