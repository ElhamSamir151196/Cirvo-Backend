<?php

namespace App\Modules\Admission\Actions;

use App\Models\User;
use App\Modules\Admission\Enums\EntryStatus;
use App\Modules\Admission\Exceptions\EntryAlreadyDecided;
use App\Modules\Admission\Models\RoomEntryRequest;
use App\Modules\Audit\Enums\AuditAction;
use App\Modules\Audit\Services\AuditLogger;
use Illuminate\Support\Facades\DB;

/** An admin lets a member into a private room (this visit, or always = on the room's list) or turns them away. Audited. */
final class DecideEntryAction
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function approve(RoomEntryRequest $request, User $admin, bool $always): RoomEntryRequest
    {
        return $this->decide($request, $admin, EntryStatus::Approved, $always);
    }

    public function deny(RoomEntryRequest $request, User $admin): RoomEntryRequest
    {
        return $this->decide($request, $admin, EntryStatus::Denied);
    }

    private function decide(RoomEntryRequest $request, User $admin, EntryStatus $decision, bool $always = false): RoomEntryRequest
    {
        return DB::transaction(function () use ($request, $admin, $decision, $always): RoomEntryRequest {
            /** @var RoomEntryRequest $locked */
            $locked = RoomEntryRequest::query()->with(['room', 'user'])->lockForUpdate()->findOrFail($request->id);
            if ($locked->status !== EntryStatus::Pending) {
                throw new EntryAlreadyDecided;
            }

            $approved = $decision === EntryStatus::Approved;
            $locked->forceFill([
                'status' => $decision,
                'granted_until' => $approved ? now()->addMinutes(RoomEntryRequest::GRANT_MINUTES) : null,
                'decided_by' => $admin->id,
                'decided_at' => now(),
            ])->save();

            if ($approved && $always) {
                $locked->room->members()->syncWithoutDetaching([$locked->user_id => ['added_by' => $admin->id, 'created_at' => now()]]);
            }

            $this->audit->record(
                $approved ? AuditAction::EntryApproved : AuditAction::EntryDenied,
                $locked, $locked->user->name,
                after: ['room' => $locked->room->name, ...($approved ? ['always' => $always] : [])],
                actor: $admin,
            );

            return $locked;
        });
    }
}
