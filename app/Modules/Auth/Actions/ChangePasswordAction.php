<?php

namespace App\Modules\Auth\Actions;

use App\Models\User;
use App\Shared\Integrations\Sms\Jobs\SendSmsJob;
use App\Shared\Integrations\Sms\SmsMessage;
use Illuminate\Support\Facades\DB;

/** A signed-in user sets a new password: every other device is signed out, and they get an SMS about it. */
final class ChangePasswordAction
{
    public function __construct(private readonly RevokeSessionAction $sessions) {}

    /** Returns how many other devices were signed out. */
    public function execute(User $user, string $password, ?string $currentTokenId): int
    {
        $revoked = DB::transaction(function () use ($user, $password, $currentTokenId): int {
            $user->forceFill(['password' => $password, 'must_change_password' => false])->save();

            return $this->sessions->revokeOthers($user, $currentTokenId);
        });

        SendSmsJob::dispatch(new SmsMessage($user->phone, __('sms.password_changed', [], $user->locale)));

        return $revoked;
    }
}
