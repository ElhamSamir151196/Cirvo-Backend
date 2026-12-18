<?php

namespace App\Modules\Reports\Models;

use App\Modules\Reports\Enums\ReportPeriod;
use App\Shared\Traits\BelongsToOrganization;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $organization_id
 * @property ReportPeriod $frequency
 * @property array<int, string> $recipients
 * @property ?array<string, string> $filters
 * @property Carbon $next_run_at
 * @property ?Carbon $last_sent_at
 */
#[Fillable(['frequency', 'recipients', 'filters', 'next_run_at', 'last_sent_at', 'created_by'])]
class ReportSchedule extends Model
{
    use BelongsToOrganization, HasUuids;

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return [
            'frequency' => ReportPeriod::class,
            'recipients' => 'array',
            'filters' => 'array',
            'next_run_at' => 'datetime',
            'last_sent_at' => 'datetime',
        ];
    }

    /** @return HasMany<ReportDelivery, $this> */
    public function deliveries(): HasMany
    {
        return $this->hasMany(ReportDelivery::class)->latest('created_at');
    }
}
