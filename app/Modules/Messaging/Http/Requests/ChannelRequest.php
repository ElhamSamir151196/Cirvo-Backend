<?php

namespace App\Modules\Messaging\Http\Requests;

use App\Modules\Member\Models\Team;
use App\Modules\Messaging\Enums\ChannelAudience;
use App\Modules\Messaging\Enums\ConversationKind;
use App\Modules\Messaging\Models\Conversation;
use App\Shared\Http\Requests\Concerns\TranslatesAttributes;
use App\Shared\Tenancy\TenantContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** A channel: name (unique among open channels), description, audience and an optional team (slug). */
final class ChannelRequest extends FormRequest
{
    use TranslatesAttributes;

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $creating = $this->isMethod('post');
        /** @var ?Conversation $channel */
        $channel = $this->route('conversation');
        $organizationId = app(TenantContext::class)->id();

        return [
            'name' => [
                $creating ? 'required' : 'sometimes', 'string', 'min:2', 'max:80',
                Rule::unique('conversations', 'name')
                    ->where('organization_id', $organizationId)
                    ->where('kind', ConversationKind::Channel->value)
                    ->whereNull('archived_at')
                    ->ignore($channel?->id),
            ],
            'description' => ['sometimes', 'nullable', 'string', 'max:300'],
            'audience' => [$creating ? 'required' : 'sometimes', Rule::enum(ChannelAudience::class)],
            'team' => ['sometimes', 'nullable', 'string', Rule::exists('teams', 'slug')->where('organization_id', $organizationId)],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function toData(): array
    {
        $data = $this->safe()->only(['name', 'description']);

        if ($this->has('audience')) {
            $data['audience'] = ChannelAudience::from((string) $this->input('audience'));
        }
        if ($this->has('team')) {
            $data['team_id'] = $this->filled('team') ? Team::query()->where('slug', $this->input('team'))->value('id') : null;
        }
        if (isset($data['name'])) {
            $data['name'] = trim(ltrim((string) $data['name'], '#'));
        }

        return $data;
    }
}
