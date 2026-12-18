<?php

namespace App\Modules\Messaging\Http\Controllers\Api\V1;

use App\Modules\Member\Support\MemberRoles;
use App\Modules\Messaging\Actions\ManageChannelAction;
use App\Modules\Messaging\Actions\StartDirectAction;
use App\Modules\Messaging\Http\Requests\ChannelRequest;
use App\Modules\Messaging\Http\Resources\ConversationResource;
use App\Modules\Messaging\Models\Conversation;
use App\Modules\Messaging\Services\ConversationAccess;
use App\Modules\Messaging\Services\Inbox;
use App\Modules\Organization\Enums\MemberStatus;
use App\Modules\Organization\Models\OrganizationMember;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Channels and direct conversations.
 *
 * @tags Messages
 */
final class ConversationController extends MessagingController
{
    public function __construct(
        ConversationAccess $access,
        private readonly Inbox $inbox,
        private readonly ManageChannelAction $channels,
        private readonly StartDirectAction $direct,
        private readonly MemberRoles $roles,
    ) {
        parent::__construct($access);
    }

    /**
     * The viewer's channels (default first, then by name) and direct conversations (latest first), each
     * with `unread_count`; `meta.unread_total` is the sidebar badge. The `#general` channel is created on
     * first use. Requires `messages.send`.
     */
    public function index(Request $request): JsonResponse
    {
        $conversations = $this->inbox->conversations($this->viewer($request));

        return $this->ok(
            ConversationResource::collection($conversations)->resolve($request),
            meta: ['unread_total' => $conversations->sum('unread_count')],
        );
    }

    /** Unread messages over all conversations (for the badge, cheap to poll). */
    public function unread(Request $request): JsonResponse
    {
        return $this->ok(['unread_total' => $this->inbox->unreadTotal($this->viewer($request))]);
    }

    /**
     * Active members to start a direct message with (name, role, team; no contact details), `search` by
     * name, up to 20.
     */
    public function people(Request $request): JsonResponse
    {
        $request->validate(['search' => ['sometimes', 'nullable', 'string', 'max:100']]);
        $viewer = $this->viewer($request);
        $search = trim((string) $request->input('search'));

        $members = OrganizationMember::query()
            ->where('status', MemberStatus::Active)
            ->where('user_id', '!=', $viewer->user->id)
            ->whereHas('user', fn ($query) => $search === '' ? $query : $query->whereRaw('lower(name) like ?', ['%'.mb_strtolower($search).'%']))
            ->with(['user:id,name', 'team:id,name'])
            ->get()
            ->sortBy(fn (OrganizationMember $member) => mb_strtolower($member->user->name))
            ->take(20)
            ->values();
        $roles = $this->roles->forUsers($viewer->organizationId, $members->pluck('user_id')->all());

        return $this->ok($members->map(fn (OrganizationMember $member) => [
            'id' => $member->user_id,
            'name' => $member->user->name,
            'role' => $roles[$member->user_id] ?? null,
            'team' => $member->team?->name,
        ]));
    }

    /** Create a channel: `name`, `description`, `audience` (everyone | mentors | students), `team` (slug). Requires `messages.manage`. */
    public function store(ChannelRequest $request): JsonResponse
    {
        $channel = $this->channels->create($request->toData(), $this->actor($request));

        return $this->created((new ConversationResource($channel->load('team')))->resolve($request), __('api.messaging.channel_created'));
    }

    /** Rename or re-target a channel (the default channel stays for everyone). Requires `messages.manage`. */
    public function update(ChannelRequest $request, Conversation $conversation): JsonResponse
    {
        abort_unless($conversation->isChannel() && $conversation->archived_at === null, 404);
        $channel = $this->channels->update($conversation, $request->toData(), $this->actor($request));

        return $this->ok((new ConversationResource($channel->load('team')))->resolve($request), __('api.messaging.channel_updated'));
    }

    /** Archive a channel: hidden for everyone, messages kept. Requires `messages.manage`. */
    public function destroy(Request $request, Conversation $conversation): JsonResponse
    {
        abort_unless($conversation->isChannel() && $conversation->archived_at === null, 404);
        $this->channels->archive($conversation, $this->actor($request));

        return $this->ok(null, __('api.messaging.channel_archived'));
    }

    /** Open (or find) the direct conversation with `user_id`, another active member. */
    public function direct(Request $request): JsonResponse
    {
        $request->validate(['user_id' => ['required', 'uuid']]);
        $viewer = $this->viewer($request);
        $conversation = $this->direct->execute($viewer, (string) $request->input('user_id'));

        $listed = $this->inbox->conversations($viewer)->firstWhere('id', $conversation->id);

        return $this->ok((new ConversationResource($listed ?? $conversation))->resolve($request));
    }

    /** Mark the conversation read up to `seq` (default: its latest message). */
    public function read(Request $request, Conversation $conversation): JsonResponse
    {
        $request->validate(['seq' => ['sometimes', 'integer', 'min:0']]);
        $viewer = $this->viewer($request);
        $this->readable($viewer, $conversation);

        return $this->ok(['last_read_seq' => $this->inbox->markRead($viewer, $conversation, $request->has('seq') ? (int) $request->input('seq') : null)]);
    }
}
