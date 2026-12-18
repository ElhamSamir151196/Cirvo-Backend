<?php

namespace App\Modules\AccessLink\Actions;

use App\Models\User;
use App\Modules\AccessLink\DTOs\CreateAccessLinkData;
use App\Modules\AccessLink\DTOs\IssuedLink;
use App\Modules\AccessLink\Enums\AccessLinkType;
use App\Modules\AccessLink\Models\AccessLink;
use App\Modules\Audit\Enums\AuditAction;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Organization\Models\Organization;
use App\Modules\Workspace\Models\Room;
use App\Modules\Workspace\Models\Workspace;
use App\Shared\Integrations\Sms\Jobs\SendSmsJob;
use App\Shared\Integrations\Sms\SmsMessage;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Creates a link. Private links get a short readable code; guest and passwordless links get a
 * 40-character random token whose hash is stored — the full URL is returned only here.
 * Link creation is audit logged (SRS §12).
 */
final class CreateAccessLinkAction
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function execute(CreateAccessLinkData $data, Organization $organization, User $actor): IssuedLink
    {
        return DB::transaction(function () use ($data, $organization, $actor): IssuedLink {
            $workspace = Workspace::query()->findOrFail($data->workspaceId);
            $room = $data->roomId !== null ? Room::query()->findOrFail($data->roomId) : null;

            $link = new AccessLink([
                'type' => $data->type,
                'name' => $data->name ?? ($room?->name ?? $workspace->name),
                'workspace_id' => $workspace->id,
                'room_id' => $room?->id,
                'target_user_id' => $data->targetUserId,
                'expires_at' => $data->expiresAt,
                'max_uses' => $data->maxUses,
                'requires_approval' => $data->requiresApproval,
                'permissions' => $data->type === AccessLinkType::Guest
                    ? [...AccessLink::DEFAULT_GUEST_PERMISSIONS, ...($data->permissions ?? [])]
                    : null,
            ]);
            $link->forceFill(['created_by' => $actor->id]);

            $secret = null;

            if ($data->type === AccessLinkType::Private) {
                $link->forceFill(['code' => $this->uniqueCode()]);
            } else {
                $secret = Str::random(AccessLink::TOKEN_LENGTH);
                $link->forceFill([
                    'token_hash' => AccessLink::hashToken($secret),
                    'token_prefix' => substr($secret, 0, 8),
                ]);
            }

            $link->save();

            $url = config('app.frontend_url').'/'.$data->type->pathPrefix().'/'.($secret ?? $link->code);

            $this->audit->record(AuditAction::LinkCreated, $link, $link->name, after: array_filter([
                'type' => $data->type->value,
                'destination' => $room?->name ?? $workspace->name,
                'expires_at' => $link->expires_at?->toIso8601String(),
                'max_uses' => $link->max_uses,
                'for' => $link->targetUser?->name,
            ], fn ($value) => $value !== null), actor: $actor);

            if ($data->sendSms && $link->targetUser !== null) {
                SendSmsJob::dispatch(new SmsMessage($link->targetUser->phone, __('sms.passwordless_link', [
                    'organization' => $organization->name,
                    'minutes' => (int) round(now()->diffInMinutes($link->expires_at)),
                    'url' => $url,
                ], $link->targetUser->locale)));
            }

            return new IssuedLink($link, $url);
        });
    }

    private function uniqueCode(): string
    {
        do {
            $code = Str::lower(Str::random(AccessLink::CODE_LENGTH));
        } while (AccessLink::query()->withoutGlobalScopes()->where('code', $code)->exists());

        return $code;
    }
}
