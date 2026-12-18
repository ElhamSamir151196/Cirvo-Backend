<?php

namespace App\Modules\AccessLink\Http\Requests;

use App\Shared\Http\Requests\Concerns\TranslatesAttributes;
use Illuminate\Foundation\Http\FormRequest;

/** A guest picks the name others will see. */
final class JoinAsGuestRequest extends FormRequest
{
    use TranslatesAttributes;

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['display_name' => ['required', 'string', 'min:2', 'max:80']];
    }

    public function displayName(): string
    {
        return trim($this->string('display_name')->toString());
    }
}
