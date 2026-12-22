<?php

namespace App\Modules\Member\Services;

use App\Models\User;
use App\Modules\Member\Models\Invitation;
use App\Shared\Integrations\Sms\Jobs\SendSmsJob;
use App\Shared\Integrations\Sms\SmsMessage;
use Illuminate\Support\Str;

/**
 * Issues a fresh invitation link and sends it by SMS.
 *
 * The link holds a random 48-character token. It is looked up by its SHA-256 hash, and kept encrypted
 * while pending so an admin can copy it: a database leak alone doesn't expose working links. Issuing a new token makes any older link for the invitation stop working.
 * The SMS is queued after the surrounding transaction commits (SendSmsJob::afterCommit).
 */
final class InvitationSender
{
    public function issueAndSend(Invitation $invitation, User $inviter, string $organizationName): Invitation
    {
        $token = Str::random(48);

        $invitation->forceFill([
            'token_hash' => Invitation::hashToken($token),
            'link_token' => $token,
            'expires_at' => now()->addDays(Invitation::VALID_DAYS),
            'last_sent_at' => now(),
            'send_count' => $invitation->send_count + 1,
        ])->save();

        $locale = app()->getLocale();

        SendSmsJob::dispatch(new SmsMessage($invitation->phone, __('sms.invitation', [
            'inviter' => $inviter->name,
            'organization' => $organizationName,
            'role' => __('sms.roles.'.$invitation->role->value, [], $locale),
            'url' => self::link($token),
        ], $locale)));

        return $invitation;
    }

    public static function link(string $token): string
    {
        return config('app.frontend_url').'/invite/'.$token;
    }
}
