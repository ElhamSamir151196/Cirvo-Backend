<?php

namespace App\Modules\Media\Http\Requests;

use App\Modules\Media\Services\MediaPasses;
use Illuminate\Foundation\Http\FormRequest;

/** Members who left a conversation, reported by the world server. */
final class MediaLeftRequest extends FormRequest
{
    public const MAX_EVENTS = 200;

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'events' => ['required', 'array', 'min:1', 'max:'.self::MAX_EVENTS],
            'events.*.user_id' => ['required', 'uuid'],
            'events.*.organization_id' => ['required', 'uuid'],
            'events.*.workspace_id' => ['required', 'uuid'],
            'events.*.space' => ['required', 'string', 'regex:'.MediaPasses::SPACE_PATTERN],
        ];
    }
}
