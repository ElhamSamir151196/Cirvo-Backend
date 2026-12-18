<?php

namespace App\Modules\Workspace\Http\Requests;

use App\Shared\Http\Requests\Concerns\TranslatesAttributes;
use Illuminate\Foundation\Http\FormRequest;

/** The "Access rules" modal: who can enter and which media features are allowed. */
final class UpdateRoomRulesRequest extends FormRequest
{
    use TranslatesAttributes;

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'is_private' => ['sometimes', 'boolean'],
            'allow_guests' => ['sometimes', 'boolean'],
            'features' => ['sometimes', 'array:microphone,camera,screen_share,recording'],
            'features.*' => ['boolean'],
        ];
    }

    /**
     * @return array{is_private?: bool, allow_guests?: bool, features?: array<string, bool>}
     */
    public function rulesData(): array
    {
        $data = [];

        foreach (['is_private', 'allow_guests'] as $key) {
            if ($this->has($key)) {
                $data[$key] = $this->boolean($key);
            }
        }

        if ($this->has('features')) {
            $data['features'] = array_map(fn ($value) => (bool) $value, (array) $this->input('features'));
        }

        return $data;
    }
}
