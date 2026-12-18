<?php

namespace App\Modules\Schedule\Http\Requests;

use App\Shared\Http\Requests\Concerns\TranslatesAttributes;
use Illuminate\Foundation\Http\FormRequest;

final class CancelSessionRequest extends FormRequest
{
    use TranslatesAttributes;

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['reason' => ['nullable', 'string', 'max:500']];
    }
}
