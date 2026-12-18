<?php

namespace App\Modules\Auth\Http\Requests;

use App\Shared\Http\Requests\Concerns\NormalizesPhone;
use Illuminate\Foundation\Http\FormRequest;

final class ForgotPasswordRequest extends FormRequest
{
    use NormalizesPhone;

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'phone' => $this->phoneRules(),
            ...$this->countryCodeRules(),
        ];
    }

    public function phone(): string
    {
        return $this->string('phone')->toString();
    }
}
