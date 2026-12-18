<?php

namespace App\Modules\Schedule\Actions;

use App\Models\User;
use App\Modules\Audit\Enums\AuditAction;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Schedule\Enums\SessionStatus;
use App\Modules\Schedule\Exceptions\SessionAlreadyStarted;
use App\Modules\Schedule\Models\ScheduledSession;
use Illuminate\Support\Facades\DB;

/** Cancel one occurrence (e.g. a mentor is travelling) or bring it back. Only before it starts. */
final class ChangeSessionAction
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function cancel(ScheduledSession $session, User $actor, ?string $reason): ScheduledSession
    {
        return $this->change($session, $actor, SessionStatus::Cancelled, $reason);
    }

    public function restore(ScheduledSession $session, User $actor): ScheduledSession
    {
        return $this->change($session, $actor, SessionStatus::Scheduled, null);
    }

    private function change(ScheduledSession $session, User $actor, SessionStatus $status, ?string $reason): ScheduledSession
    {
        return DB::transaction(function () use ($session, $actor, $status, $reason): ScheduledSession {
            /** @var ScheduledSession $locked */
            $locked = ScheduledSession::query()->lockForUpdate()->findOrFail($session->id);

            if ($locked->hasStarted()) {
                throw new SessionAlreadyStarted;
            }

            if ($locked->status === $status) {
                return $locked;
            }

            $locked->fill(['status' => $status, 'cancel_reason' => $reason])->save();
            $this->audit->record(
                $status === SessionStatus::Cancelled ? AuditAction::SessionCancelled : AuditAction::SessionRestored,
                $locked, $locked->title, after: ['date' => $locked->local_date->toDateString()], reason: $reason, actor: $actor,
            );

            return $locked;
        });
    }
}
