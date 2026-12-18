<?php

namespace App\Modules\AccessLink\Http\Requests;

use App\Shared\Http\Requests\Concerns\TranslatesAttributes;
use Illuminate\Foundation\Http\FormRequest;

final class ConsumePasswordlessLinkRequest extends FormRequest
{
    use TranslatesAttributes;

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['device_name' => ['sometimes', 'string', 'max:100']];
    }

    public function deviceName(): string
    {
        return $this->string('device_name', 'web')->toString();
    }
}
