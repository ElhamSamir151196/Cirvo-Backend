<?php

namespace App\Modules\Attendance\Http\Requests;

use App\Modules\Attendance\Enums\PresenceEventType;
use App\Shared\Http\Requests\Concerns\TranslatesAttributes;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** One presence signal from the web app or the mobile app. */
final class PresenceRequest extends FormRequest
{
    use TranslatesAttributes;

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'type' => ['required', Rule::in(array_map(fn (PresenceEventType $type) => $type->value, PresenceEventType::fromClients()))],
            'connection_id' => ['required', 'string', 'max:64', 'regex:/^[A-Za-z0-9_\-:.]+$/'],
            'source' => ['sometimes', 'in:web,mobile'],
            'event_id' => ['nullable', 'uuid'],
            'client_time' => ['nullable', 'date'],
        ];
    }
}
