<?php

namespace App\Modules\Messaging\Http\Requests;

use App\Modules\Messaging\Models\Message;
use App\Shared\Http\Requests\Concerns\TranslatesAttributes;
use Illuminate\Foundation\Http\FormRequest;

final class MessageRequest extends FormRequest
{
    use TranslatesAttributes;

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('body'))) {
            $this->merge(['body' => trim($this->input('body'))]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'body' => ['required', 'string', 'max:'.Message::MAX_LENGTH],
            'client_id' => ['sometimes', 'nullable', 'string', 'max:64'],
        ];
    }
}
