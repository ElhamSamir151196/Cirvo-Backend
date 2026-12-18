<?php

namespace App\Modules\Member\Services;

use App\Models\User;
use App\Modules\Audit\Enums\AuditAction;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Member\Models\Team;
use Illuminate\Support\Facades\DB;

/** Create / rename / delete teams. Deleting a team keeps its members (they become "no team"). */
final class TeamService
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function create(string $name, User $actor): Team
    {
        return DB::transaction(function () use ($name, $actor): Team {
            $team = Team::query()->create(['name' => $name]);
            $this->audit->record(AuditAction::TeamCreated, $team, $team->name, actor: $actor);

            return $team;
        });
    }

    public function rename(Team $team, string $name, User $actor): Team
    {
        if ($team->name === $name) {
            return $team;
        }

        return DB::transaction(function () use ($team, $name, $actor): Team {
            $before = $team->name;
            $team->update(['name' => $name]);
            $this->audit->record(AuditAction::TeamRenamed, $team, $name, ['name' => $before], ['name' => $name], actor: $actor);

            return $team;
        });
    }

    public function delete(Team $team, User $actor): void
    {
        DB::transaction(function () use ($team, $actor): void {
            $team->memberships()->update(['team_id' => null]);
            $team->delete();
            $this->audit->record(AuditAction::TeamDeleted, $team, $team->name, actor: $actor);
        });
    }
}
