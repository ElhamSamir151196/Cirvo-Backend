<?php

namespace App\Modules\Reports\Http\Requests;

use App\Modules\Reports\Enums\ReportPeriod;
use App\Shared\Http\Requests\Concerns\TranslatesAttributes;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class ReportRequest extends FormRequest
{
    use TranslatesAttributes;

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'period' => ['sometimes', Rule::enum(ReportPeriod::class)],
            'date' => ['sometimes', 'date_format:Y-m-d'],
            'team' => ['sometimes', 'nullable', 'string', 'max:120'],
            'role' => ['sometimes', 'nullable', 'in:admin,mentor,student'],
            'member' => ['sometimes', 'nullable', 'uuid'],
        ];
    }

    public function period(): ReportPeriod
    {
        return ReportPeriod::from((string) $this->input('period', ReportPeriod::Weekly->value));
    }
}
