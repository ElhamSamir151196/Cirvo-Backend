<?php

namespace App\Modules\Member\Http\Requests;

use App\Modules\Member\Models\Team;
use App\Shared\Tenancy\TenantContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Create or rename a team. Names are unique inside the organization. */
final class SaveTeamRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $team = $this->route('team');

        return [
            'name' => [
                'required', 'string', 'min:2', 'max:100',
                Rule::unique('teams', 'name')
                    ->where('organization_id', app(TenantContext::class)->id())
                    ->ignore($team instanceof Team ? $team->id : null),
            ],
        ];
    }

    public function name(): string
    {
        return trim($this->string('name')->toString());
    }
}
