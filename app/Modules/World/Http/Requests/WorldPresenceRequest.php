<?php

namespace App\Modules\World\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** A batch of presence signals observed by the world server. */
final class WorldPresenceRequest extends FormRequest
{
    public const MAX_EVENTS = 500;

    /** Signals the world server reports (breaks are not part of the office). */
    public const TYPES = ['joined', 'heartbeat', 'left', 'idle_started', 'idle_ended'];

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'events' => ['required', 'array', 'min:1', 'max:'.self::MAX_EVENTS],
            'events.*.event_id' => ['required', 'uuid'],
            'events.*.user_id' => ['required', 'uuid'],
            'events.*.organization_id' => ['required', 'uuid'],
            'events.*.connection_id' => ['required', 'string', 'max:64'],
            'events.*.type' => ['required', 'in:'.implode(',', self::TYPES)],
        ];
    }
}
