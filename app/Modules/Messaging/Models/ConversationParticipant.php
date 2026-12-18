<?php

namespace App\Modules\Messaging\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Read state of one member in one conversation (scoped through the conversation).
 *
 * @property string $id
 * @property string $conversation_id
 * @property string $user_id
 * @property int $last_read_seq
 */
#[Fillable(['conversation_id', 'user_id', 'last_read_seq'])]
class ConversationParticipant extends Model
{
    use HasUuids;

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return ['last_read_seq' => 'integer'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
