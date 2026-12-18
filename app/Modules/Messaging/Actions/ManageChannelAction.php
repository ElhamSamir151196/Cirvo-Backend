<?php

namespace App\Modules\Messaging\Actions;

use App\Models\User;
use App\Modules\Audit\Enums\AuditAction;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Messaging\Enums\ChannelAudience;
use App\Modules\Messaging\Enums\ConversationKind;
use App\Modules\Messaging\Exceptions\DefaultChannelLocked;
use App\Modules\Messaging\Models\Conversation;

/** Create, change and archive channels (`messages.manage`, audited). */
final class ManageChannelAction
{
    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * @param  array{name: string, description?: ?string, audience: ChannelAudience, team_id?: ?string}  $data
     */
    public function create(array $data, User $actor): Conversation
    {
        $channel = Conversation::query()->create([...$data, 'kind' => ConversationKind::Channel, 'created_by' => $actor->id]);
        $this->audit->record(AuditAction::ChannelCreated, $channel, $channel->name, after: $this->snapshot($channel), actor: $actor);

        return $channel;
    }

    /**
     * @param  array{name?: string, description?: ?string, audience?: ChannelAudience, team_id?: ?string}  $data
     */
    public function update(Conversation $channel, array $data, User $actor): Conversation
    {
        $before = $this->snapshot($channel);
        $channel->fill($data);

        if ($channel->is_default && ($channel->audience !== ChannelAudience::Everyone || $channel->team_id !== null)) {
            throw new DefaultChannelLocked;
        }

        $channel->save();
        $this->audit->record(AuditAction::ChannelUpdated, $channel, $channel->name, before: $before, after: $this->snapshot($channel), actor: $actor);

        return $channel;
    }

    /** Archived channels disappear for everyone; their messages are kept. */
    public function archive(Conversation $channel, User $actor): void
    {
        if ($channel->is_default) {
            throw new DefaultChannelLocked;
        }

        $channel->update(['archived_at' => now()]);
        $this->audit->record(AuditAction::ChannelArchived, $channel, $channel->name, before: $this->snapshot($channel), actor: $actor);
    }

    /**
     * @return array<string, mixed>
     */
    private function snapshot(Conversation $channel): array
    {
        return [
            'name' => $channel->name,
            'description' => $channel->description,
            'audience' => $channel->audience?->value,
            'team' => $channel->team_id === null ? null : $channel->team()->value('name'),
        ];
    }
}
