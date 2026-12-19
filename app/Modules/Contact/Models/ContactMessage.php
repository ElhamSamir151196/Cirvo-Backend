<?php

namespace App\Modules\Contact\Models;

use App\Models\User;
use App\Modules\Contact\Enums\ContactMessageStatus;
use App\Modules\Contact\Enums\TeamSize;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A message sent from the public Contact page (sales or demo request). Platform level: it belongs to
 * no organization, so only the platform operator reads it.
 *
 * @property string $id
 * @property string $name
 * @property string|null $organization
 * @property string $email
 * @property string|null $phone
 * @property TeamSize $team_size
 * @property string $message
 * @property string $locale
 * @property string|null $ip
 * @property ContactMessageStatus $status
 * @property string|null $handled_by
 * @property Carbon|null $handled_at
 * @property Carbon|null $created_at
 */
final class ContactMessage extends Model
{
    use HasUuids;

    protected $fillable = ['name', 'organization', 'email', 'phone', 'team_size', 'message', 'locale', 'ip'];

    protected $attributes = ['status' => 'new'];

    protected function casts(): array
    {
        return [
            'team_size' => TeamSize::class,
            'status' => ContactMessageStatus::class,
            'handled_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function handler(): BelongsTo
    {
        return $this->belongsTo(User::class, 'handled_by');
    }
}
