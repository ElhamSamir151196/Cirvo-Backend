<?php

namespace App\Modules\Reports\Models;

use App\Shared\Casts\LocalDate;
use App\Shared\Traits\BelongsToOrganization;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property ?string $report_schedule_id
 * @property CarbonImmutable $period_from
 * @property CarbonImmutable $period_to
 * @property array<int, string> $recipients
 * @property string $status sent | failed
 * @property ?string $error
 * @property Carbon $created_at
 */
#[Fillable(['organization_id', 'report_schedule_id', 'period_from', 'period_to', 'recipients', 'status', 'error'])]
class ReportDelivery extends Model
{
    use BelongsToOrganization, HasUuids;

    public const UPDATED_AT = null;

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return ['period_from' => LocalDate::class, 'period_to' => LocalDate::class, 'recipients' => 'array'];
    }
}
