<?php

namespace App\Modules\Attendance\Http\Requests;

use App\Shared\Http\Requests\Concerns\TranslatesAttributes;
use Illuminate\Foundation\Http\FormRequest;

final class MonthRequest extends FormRequest
{
    use TranslatesAttributes;

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['month' => ['sometimes', 'date_format:Y-m']];
    }
}
