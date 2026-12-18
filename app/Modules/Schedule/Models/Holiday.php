<?php

namespace App\Modules\Schedule\Models;

use App\Shared\Casts\LocalDate;
use App\Shared\Traits\BelongsToOrganization;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * A day without sessions for the whole organization.
 *
 * @property string $id
 * @property CarbonImmutable $date
 * @property string $name
 */
#[Fillable(['date', 'name'])]
class Holiday extends Model
{
    use BelongsToOrganization, HasUuids;

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return ['date' => LocalDate::class];
    }
}
