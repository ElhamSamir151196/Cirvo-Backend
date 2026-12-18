<?php

namespace App\Modules\Member\Filters\Rules;

use App\Shared\Filters\Contracts\Filter;
use Illuminate\Database\Eloquent\Builder;

/** `filter[team]=frontend` (team slug, comma list allowed) or `filter[team]=none` for members without a team. */
final class MemberTeamFilter implements Filter
{
    public function apply(Builder $query, mixed $value): void
    {
        $slugs = is_array($value) ? $value : explode(',', (string) $value);

        if ($slugs === ['none']) {
            $query->whereNull('organization_members.team_id');

            return;
        }

        $query->whereHas('team', fn (Builder $team) => $team->whereIn('slug', $slugs));
    }
}
