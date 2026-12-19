<?php

namespace App\Modules\Media\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class MediaTokenRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            // From the world server's `media` message.
            'pass' => ['required', 'string', 'max:4096'],
        ];
    }
}
