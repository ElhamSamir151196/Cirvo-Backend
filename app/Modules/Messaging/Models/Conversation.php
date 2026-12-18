<?php

namespace App\Modules\Messaging\Models;

use App\Models\User;
use App\Modules\Member\Models\Team;
use App\Modules\Messaging\Enums\ChannelAudience;
use App\Modules\Messaging\Enums\ConversationKind;
use App\Shared\Traits\BelongsToOrganization;
use App\Shared\Traits\HasSlug;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A channel or a direct conversation.
 *
 * @property string $id
 * @property string $organization_id
 * @property ConversationKind $kind
 * @property ?string $name
 * @property string $slug
 * @property ?string $description
 * @property ?ChannelAudience $audience
 * @property ?string $team_id
 * @property bool $is_default
 * @property ?string $direct_key
 * @property int $last_seq
 * @property ?Carbon $last_message_at
 * @property ?Carbon $archived_at
 */
#[Fillable(['kind', 'name', 'slug', 'description', 'audience', 'team_id', 'is_default', 'direct_key', 'created_by', 'archived_at'])]
class Conversation extends Model
{
    use BelongsToOrganization, HasSlug, HasUuids;

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return [
            'kind' => ConversationKind::class,
            'audience' => ChannelAudience::class,
            'is_default' => 'boolean',
            'last_seq' => 'integer',
            'last_message_at' => 'datetime',
            'archived_at' => 'datetime',
        ];
    }

    protected function slugScope(): array
    {
        return ['organization_id'];
    }

    /** Direct conversations get a random slug (they are never shown in a URL). */
    protected function slugSource(): string
    {
        return $this->kind === ConversationKind::Direct ? 'direct_key' : 'name';
    }

    public function isChannel(): bool
    {
        return $this->kind === ConversationKind::Channel;
    }

    /** @return BelongsTo<Team, $this> */
    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }

    /** @return HasMany<ConversationParticipant, $this> */
    public function participants(): HasMany
    {
        return $this->hasMany(ConversationParticipant::class);
    }

    /** @return BelongsToMany<User, $this> */
    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'conversation_participants');
    }

    /** @return HasMany<Message, $this> */
    public function messages(): HasMany
    {
        return $this->hasMany(Message::class);
    }
}
