<?php

namespace App\Modules\Messaging\Http\Controllers\Api\V1;

use App\Modules\Messaging\Actions\ChangeMessageAction;
use App\Modules\Messaging\Actions\SendMessageAction;
use App\Modules\Messaging\Http\Requests\MessageRequest;
use App\Modules\Messaging\Http\Resources\MessageResource;
use App\Modules\Messaging\Models\Conversation;
use App\Modules\Messaging\Models\Message;
use App\Modules\Messaging\Services\ConversationAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Messages of a conversation.
 *
 * @tags Messages
 */
final class MessageController extends MessagingController
{
    public const PAGE = 50;

    public function __construct(
        ConversationAccess $access,
        private readonly SendMessageAction $send,
        private readonly ChangeMessageAction $change,
    ) {
        parent::__construct($access);
    }

    /**
     * Messages oldest → newest. Pages go backwards: pass `before` (a `seq`) for older ones;
     * `meta.has_more` says whether there are any. Up to `limit` (default 50, max 100).
     */
    public function index(Request $request, Conversation $conversation): JsonResponse
    {
        $request->validate(['before' => ['sometimes', 'integer', 'min:1'], 'limit' => ['sometimes', 'integer', 'min:1', 'max:100']]);
        $this->readable($this->viewer($request), $conversation);
        $limit = (int) $request->input('limit', self::PAGE);

        $page = $conversation->messages()
            ->when($request->has('before'), fn ($query) => $query->where('seq', '<', (int) $request->input('before')))
            ->with('author:id,name')
            ->orderByDesc('seq')
            ->limit($limit + 1)
            ->get();

        return $this->ok(
            MessageResource::collection($page->take($limit)->reverse()->values())->resolve($request),
            meta: ['has_more' => $page->count() > $limit, 'last_seq' => $conversation->last_seq],
        );
    }

    /**
     * Send `body` (up to 4000 characters). `client_id` makes retries safe: the same id returns the stored
     * message (200) instead of sending it twice (201). Broadcast as `message.sent`. Requires `messages.send`.
     */
    public function store(MessageRequest $request, Conversation $conversation): JsonResponse
    {
        $viewer = $this->viewer($request);
        $this->readable($viewer, $conversation);

        [$message, $created] = $this->send->execute($viewer, $conversation, (string) $request->input('body'), $request->input('client_id'));
        $data = (new MessageResource($message))->resolve($request);

        return $created ? $this->created($data) : $this->ok($data);
    }

    /** Edit your own message within 15 minutes of sending it. */
    public function update(MessageRequest $request, Message $message): JsonResponse
    {
        $viewer = $this->viewer($request);
        $this->readable($viewer, $message->conversation);

        return $this->ok((new MessageResource($this->change->edit($viewer, $message, (string) $request->input('body'))))->resolve($request));
    }

    /** Delete your own message, or anyone's with `messages.manage` (audited). The thread shows "message deleted". */
    public function destroy(Request $request, Message $message): JsonResponse
    {
        $viewer = $this->viewer($request);
        $this->readable($viewer, $message->conversation);

        return $this->ok((new MessageResource($this->change->delete($viewer, $message)))->resolve($request), __('api.messaging.deleted'));
    }
}
