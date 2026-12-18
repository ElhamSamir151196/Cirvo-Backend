<?php

namespace App\Modules\AccessLink\Actions;

use App\Models\User;
use App\Modules\AccessLink\Enums\GuestStatus;
use App\Modules\AccessLink\Exceptions\GuestNotPending;
use App\Modules\AccessLink\Models\GuestSession;
use App\Modules\Audit\Enums\AuditAction;
use App\Modules\Audit\Services\AuditLogger;
use Illuminate\Support\Facades\DB;

/** A host lets a waiting guest in, or turns them away (links with host approval). Audited. */
final class DecideGuestAction
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function approve(GuestSession $guest, User $host): GuestSession
    {
        return $this->decide($guest, $host, GuestStatus::Approved);
    }

    public function deny(GuestSession $guest, User $host): GuestSession
    {
        return $this->decide($guest, $host, GuestStatus::Denied);
    }

    private function decide(GuestSession $guest, User $host, GuestStatus $decision): GuestSession
    {
        return DB::transaction(function () use ($guest, $host, $decision): GuestSession {
            /** @var GuestSession $locked */
            $locked = GuestSession::query()->lockForUpdate()->findOrFail($guest->id);

            if ($locked->status !== GuestStatus::Pending || $locked->expires_at->isPast()) {
                throw new GuestNotPending;
            }

            $locked->forceFill(['status' => $decision, 'decided_by' => $host->id, 'decided_at' => now()])->save();

            $this->audit->record(
                $decision === GuestStatus::Approved ? AuditAction::GuestApproved : AuditAction::GuestDenied,
                $locked, $locked->display_name, after: ['link' => $locked->accessLink->name], actor: $host,
            );

            return $locked;
        });
    }
}
