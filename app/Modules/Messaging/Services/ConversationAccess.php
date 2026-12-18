<?php

namespace App\Modules\Messaging\Services;

use App\Models\User;
use App\Modules\Member\Support\MemberRoles;
use App\Modules\Messaging\DTOs\Viewer;
use App\Modules\Messaging\Enums\ChannelAudience;
use App\Modules\Messaging\Enums\ConversationKind;
use App\Modules\Messaging\Models\Conversation;
use App\Modules\Organization\Enums\MemberStatus;
use App\Modules\Organization\Enums\Permission;
use App\Modules\Organization\Models\OrganizationMember;
use Illuminate\Database\Eloquent\Builder;

/**
 * Who reads which conversation:
 *  - channels: members of the channel's audience (and team, when set); `messages.manage` reads all;
 *  - direct conversations: their two participants only.
 * Archived channels are hidden from everyone.
 */
final class ConversationAccess
{
    public function __construct(private readonly MemberRoles $roles) {}

    /** The viewer for an active member of the current organization, or null if they aren't one. */
    public function viewer(User $user, string $organizationId): ?Viewer
    {
        $member = OrganizationMember::query()
            ->withoutGlobalScopes()
            ->where('organization_id', $organizationId)
            ->where('user_id', $user->id)
            ->where('status', MemberStatus::Active)
            ->first();

        if ($member === null) {
            return null;
        }

        return new Viewer(
            user: $user,
            organizationId: $organizationId,
            role: $this->roles->of($user, $organizationId),
            teamId: $member->team_id,
            canManage: $user->can(Permission::MessagesManage->value),
            joinedAt: $member->joined_at ?? $member->created_at,
        );
    }

    /**
     * Conversations the viewer can read (current tenant).
     *
     * @return Builder<Conversation>
     */
    public function visible(Viewer $viewer): Builder
    {
        return Conversation::query()
            ->whereNull('archived_at')
            ->where(function (Builder $query) use ($viewer): void {
                $query->where(fn (Builder $channels) => $this->channelsOf($channels, $viewer))
                    ->orWhere(fn (Builder $direct) => $direct
                        ->where('kind', ConversationKind::Direct)
                        ->whereHas('participants', fn (Builder $participants) => $participants->where('user_id', $viewer->user->id)));
            });
    }

    public function canRead(Viewer $viewer, Conversation $conversation): bool
    {
        return $conversation->organization_id === $viewer->organizationId
            && $this->visible($viewer)->whereKey($conversation->id)->exists();
    }

    /** @param  Builder<Conversation>  $query */
    private function channelsOf(Builder $query, Viewer $viewer): void
    {
        $query->where('kind', ConversationKind::Channel);

        if ($viewer->canManage) {
            return;
        }

        $query->whereIn('audience', array_map(fn (ChannelAudience $audience) => $audience->value, ChannelAudience::of($viewer->role)))
            ->where(fn (Builder $team) => $team->whereNull('team_id')->orWhere('team_id', $viewer->teamId));
    }
}
