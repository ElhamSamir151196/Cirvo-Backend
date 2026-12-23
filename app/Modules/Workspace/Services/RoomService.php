<?php

namespace App\Modules\Workspace\Services;

use App\Models\User;
use App\Modules\Audit\Enums\AuditAction;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Workspace\Models\Room;
use App\Modules\Workspace\Models\Workspace;
use Illuminate\Support\Facades\DB;

/** Rooms: create, edit, access rules ("Access rules" modal), private member list, delete. Audited. */
final class RoomService
{
    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(Workspace $workspace, array $data, User $actor): Room
    {
        return DB::transaction(function () use ($workspace, $data, $actor): Room {
            $data['sort_order'] ??= (int) $workspace->rooms()->max('sort_order') + 1;
            $room = $workspace->rooms()->create($data);
            $this->audit->record(AuditAction::RoomCreated, $room, $room->name, after: ['workspace' => $workspace->name, 'private' => $room->is_private], actor: $actor);

            return $room->refresh();
        });
    }

    /**
     * Name, type, color, capacity, map area.
     *
     * @param  array<string, mixed>  $data
     */
    public function update(Room $room, array $data, User $actor): Room
    {
        return DB::transaction(function () use ($room, $data, $actor): Room {
            [$before, $after] = $this->changes($room, $data);

            if ($after !== []) {
                $room->update($data);
                $this->audit->record(AuditAction::RoomUpdated, $room, $room->name, $before, $after, actor: $actor);
            }

            return $room;
        });
    }

    /**
     * Access rules: private, guests, and media features.
     *
     * @param  array{is_private?: bool, allow_guests?: bool, features?: array<string, bool>}  $rules
     */
    public function updateRules(Room $room, array $rules, User $actor): Room
    {
        return DB::transaction(function () use ($room, $rules, $actor): Room {
            $before = $this->rules($room);
            $room->fill([
                'is_private' => $rules['is_private'] ?? $room->is_private,
                'allow_guests' => $rules['allow_guests'] ?? $room->allow_guests,
                'features' => [...$room->features, ...($rules['features'] ?? [])],
            ])->save();

            $after = $this->rules($room);
            $changed = array_keys(array_diff_assoc($after, $before));

            if ($changed !== []) {
                $this->audit->record(
                    AuditAction::RoomRulesChanged, $room, $room->name,
                    array_intersect_key($before, array_flip($changed)), array_intersect_key($after, array_flip($changed)), actor: $actor,
                );
            }

            return $room;
        });
    }

    /**
     * Replaces who may enter a private room. Ids must already be validated as members of the organization.
     *
     * @param  array<int, string>  $userIds
     */
    public function syncMembers(Room $room, array $userIds, User $actor): Room
    {
        return DB::transaction(function () use ($room, $userIds, $actor): Room {
            $result = $room->members()->syncWithPivotValues($userIds, ['added_by' => $actor->id, 'created_at' => now()]);
            // Taken off the list: an earlier "let in" doesn't keep them in.
            DB::table('room_entry_requests')->where('room_id', $room->id)->whereIn('user_id', $result['detached'])->update(['granted_until' => null]);
            $added = count($result['attached']);
            $removed = count($result['detached']);

            if ($added + $removed > 0) {
                $this->audit->record(AuditAction::RoomMembersChanged, $room, $room->name, after: ['added' => $added, 'removed' => $removed], actor: $actor);
            }

            return $room;
        });
    }

    public function delete(Room $room, User $actor): void
    {
        DB::transaction(function () use ($room, $actor): void {
            $room->delete();
            $this->audit->record(AuditAction::RoomDeleted, $room, $room->name, actor: $actor);
        });
    }

    /**
     * Flat rules map, for audit diffs.
     *
     * @return array<string, bool>
     */
    private function rules(Room $room): array
    {
        $rules = ['private' => $room->is_private, 'allow_guests' => $room->allow_guests];

        foreach ($room->features as $feature => $enabled) {
            $rules[$feature] = (bool) $enabled;
        }

        return $rules;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{0: array<string, mixed>, 1: array<string, mixed>}
     */
    private function changes(Room $room, array $data): array
    {
        $before = [];
        $after = [];

        foreach ($data as $key => $value) {
            $current = $room->getAttribute($key);
            $current = $current instanceof \BackedEnum ? $current->value : $current;
            $new = $value instanceof \BackedEnum ? $value->value : $value;

            if ($current !== $new) {
                $before[$key] = $current;
                $after[$key] = $new;
            }
        }

        return [$before, $after];
    }
}
