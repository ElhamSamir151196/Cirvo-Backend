<?php

namespace App\Modules\Reports\Http\Requests;

use App\Modules\Reports\Enums\ReportPeriod;
use App\Shared\Http\Requests\Concerns\TranslatesAttributes;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** "Email schedule": how often and to whom (up to 10 addresses). */
final class ReportScheduleRequest extends FormRequest
{
    use TranslatesAttributes;

    protected function prepareForValidation(): void
    {
        // The design has one text field: "a@x.com, b@y.com" is accepted as well as a list.
        if (is_string($this->input('recipients'))) {
            $this->merge(['recipients' => array_values(array_filter(array_map('trim', preg_split('/[,;\s]+/', $this->input('recipients')) ?: [])))]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'frequency' => ['required', Rule::enum(ReportPeriod::class)],
            'recipients' => ['required', 'array', 'min:1', 'max:10'],
            'recipients.*' => ['required', 'email:rfc', 'max:191'],
            'team' => ['sometimes', 'nullable', 'string', 'max:120'],
        ];
    }
}
