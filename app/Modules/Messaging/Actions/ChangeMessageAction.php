<?php

namespace App\Modules\Messaging\Actions;

use App\Modules\Audit\Enums\AuditAction;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Messaging\DTOs\Viewer;
use App\Modules\Messaging\Events\MessageBroadcast;
use App\Modules\Messaging\Exceptions\MessageNotDeletable;
use App\Modules\Messaging\Exceptions\MessageNotEditable;
use App\Modules\Messaging\Http\Resources\MessageResource;
use App\Modules\Messaging\Models\Message;
use Illuminate\Support\Str;

/**
 * Authors edit their message for a short time and delete it any time; moderators (`messages.manage`)
 * delete anyone's message, which is audited. Both are broadcast as `message.updated`.
 */
final class ChangeMessageAction
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function edit(Viewer $viewer, Message $message, string $body): Message
    {
        $editable = $message->user_id === $viewer->user->id
            && ! $message->isDeleted()
            && $message->created_at->greaterThan(now()->subMinutes(Message::EDIT_MINUTES));

        if (! $editable) {
            throw new MessageNotEditable;
        }

        if ($body !== $message->body) {
            $message->update(['body' => $body, 'edited_at' => now()]);
            $this->broadcast($message);
        }

        return $message;
    }

    public function delete(Viewer $viewer, Message $message): Message
    {
        $own = $message->user_id === $viewer->user->id;

        if (! $own && ! $viewer->canManage) {
            throw new MessageNotDeletable;
        }
        if ($message->isDeleted()) {
            return $message;
        }

        $removed = $message->body;
        $message->update(['body' => null, 'deleted_at' => now(), 'deleted_by' => $viewer->user->id]);

        if (! $own) {
            $this->audit->record(
                AuditAction::MessageRemoved,
                $message,
                $message->author?->name,
                before: ['body' => Str::limit((string) $removed, 200)],
                actor: $viewer->user,
            );
        }

        $this->broadcast($message);

        return $message;
    }

    private function broadcast(Message $message): void
    {
        MessageBroadcast::dispatch($message->conversation_id, MessageBroadcast::UPDATED, (new MessageResource($message->loadMissing('author:id,name')))->resolve());
    }
}
