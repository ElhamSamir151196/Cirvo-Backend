<?php

namespace App\Modules\Messaging\Models;

use App\Models\User;
use App\Shared\Traits\BelongsToOrganization;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One message. Deleting keeps the row (the thread stays readable as "message deleted") and clears the body.
 *
 * @property string $id
 * @property string $conversation_id
 * @property int $seq
 * @property ?string $user_id
 * @property ?string $body
 * @property ?string $client_id
 * @property ?Carbon $edited_at
 * @property ?Carbon $deleted_at
 * @property Carbon $created_at
 */
#[Fillable(['conversation_id', 'seq', 'user_id', 'body', 'client_id', 'edited_at', 'deleted_by', 'deleted_at'])]
class Message extends Model
{
    use BelongsToOrganization, HasUuids;

    /** Authors may edit their message for this long. */
    public const EDIT_MINUTES = 15;

    public const MAX_LENGTH = 4000;

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return ['seq' => 'integer', 'edited_at' => 'datetime', 'deleted_at' => 'datetime'];
    }

    public function isDeleted(): bool
    {
        return $this->deleted_at !== null;
    }

    /** @return BelongsTo<User, $this> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /** @return BelongsTo<Conversation, $this> */
    public function conversation(): BelongsTo
    {
        return $this->belongsTo(Conversation::class);
    }
}
